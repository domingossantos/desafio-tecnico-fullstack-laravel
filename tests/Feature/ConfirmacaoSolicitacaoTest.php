<?php

use App\DTOs\ConfirmarSolicitacaoDTO;
use App\Enums\EtapaSolicitacao;
use App\Enums\SituacaoSolicitacao;
use App\Jobs\ProcessarSolicitacaoReembolso;
use App\Models\Despesa;
use App\Models\SolicitacaoReembolso;
use App\Models\User;
use App\Services\SolicitacaoReembolsoService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Queue\Events\JobQueued;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

pest()->use(DatabaseTransactions::class);

test('envia a solicitação pela rota e registra somente um Job real para o primeiro ciclo', function () {
    $solicitacao = SolicitacaoReembolso::factory()->create([
        'etapa_atual' => EtapaSolicitacao::REVISAO,
        'cpf' => '52998224725',
    ]);
    Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create(['valor_centavos' => 3500]);
    $ultimoJobId = DB::table('jobs')->max('id') ?? 0;
    $url = route('solicitacoes.confirmar', $solicitacao->protocolo);

    $this->actingAs($solicitacao->usuario)
        ->post($url, ['protocolo' => (string) Str::ulid()])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('mensagem_confirmacao', 'Solicitação enviada com sucesso. Aguarde o processamento.');

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('dashboard')
            ->where('mensagemConfirmacao', 'Solicitação enviada com sucesso. Aguarde o processamento.')
            ->where('solicitacoes.0.protocolo', $solicitacao->protocolo)
            ->where('solicitacoes.0.situacao', SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO->value)
            ->where('solicitacoes.0.url', route('solicitacoes.detalhes', $solicitacao->protocolo))
        );

    $this->post($url)
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('mensagem_confirmacao', 'Esta solicitação já foi enviada.');

    $registro = DB::table('jobs')->where('id', '>', $ultimoJobId)->sole();
    expect($registro->queue)->toBe('reembolsos');
    expect($registro->attempts)->toBe(0);
    $payload = json_decode($registro->payload, true, flags: JSON_THROW_ON_ERROR);
    expect($payload['displayName'])->toBe(ProcessarSolicitacaoReembolso::class);
    $job = unserialize($payload['data']['command'], ['allowed_classes' => [ProcessarSolicitacaoReembolso::class]]);
    expect($job->solicitacaoId)->toBe($solicitacao->id);
    expect($job->cicloProcessamento)->toBe(1);

    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'situacao' => SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO->value,
        'ciclo_processamento' => 1,
        'total_solicitado_centavos' => 3500,
    ]);
});

test('reverte a confirmação e o registro do Job quando o enfileiramento falha', function () {
    $solicitacao = SolicitacaoReembolso::factory()->create([
        'etapa_atual' => EtapaSolicitacao::REVISAO,
        'cpf' => '52998224725',
        'total_solicitado_centavos' => 100,
    ]);
    Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create(['valor_centavos' => 3500]);
    $quantidadeJobs = DB::table('jobs')->count();
    $this->actingAs($solicitacao->usuario);
    Event::listen(JobQueued::class, function (JobQueued $evento): void {
        if ($evento->job instanceof ProcessarSolicitacaoReembolso) {
            throw new RuntimeException('Falha ao enfileirar o Job.');
        }
    });

    expect(fn () => app(SolicitacaoReembolsoService::class)->confirmar(
        new ConfirmarSolicitacaoDTO($solicitacao->usuario_id, $solicitacao->protocolo),
    ))->toThrow(RuntimeException::class, 'Falha ao enfileirar o Job.');

    $this->assertDatabaseCount('jobs', $quantidadeJobs);
    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'situacao' => SituacaoSolicitacao::RASCUNHO->value,
        'enviada_em' => null,
        'ciclo_processamento' => 0,
        'total_solicitado_centavos' => 100,
    ]);
});

test('protege a rota de confirmação contra visitantes e outros usuários', function () {
    $solicitacao = SolicitacaoReembolso::factory()->create([
        'etapa_atual' => EtapaSolicitacao::REVISAO,
        'cpf' => '52998224725',
    ]);
    Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create();
    $quantidadeJobs = DB::table('jobs')->count();
    $url = route('solicitacoes.confirmar', $solicitacao->protocolo);

    $this->post($url)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->post($url)->assertNotFound();

    $this->assertDatabaseCount('jobs', $quantidadeJobs);
    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'situacao' => SituacaoSolicitacao::RASCUNHO->value,
    ]);
});

test('retorna à revisão com erro quando uma solicitação sem despesas é enviada', function () {
    $solicitacao = SolicitacaoReembolso::factory()->create([
        'etapa_atual' => EtapaSolicitacao::REVISAO,
        'cpf' => '52998224725',
    ]);
    $quantidadeJobs = DB::table('jobs')->count();
    $revisao = route('solicitacoes.revisao', $solicitacao->protocolo);

    $this->actingAs($solicitacao->usuario)
        ->from($revisao)
        ->post(route('solicitacoes.confirmar', $solicitacao->protocolo))
        ->assertRedirect($revisao)
        ->assertSessionHasErrors(['despesas' => 'Adicione pelo menos uma despesa para confirmar a solicitação.']);

    $this->assertDatabaseCount('jobs', $quantidadeJobs);
    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'situacao' => SituacaoSolicitacao::RASCUNHO->value,
    ]);
});

test('confirma solicitação revisada recalculando o total e registrando o primeiro ciclo de processamento', function () {
    $agora = now()->startOfSecond();
    $this->travelTo($agora);
    $solicitacao = SolicitacaoReembolso::factory()->create([
        'etapa_atual' => EtapaSolicitacao::REVISAO,
        'cpf' => '52998224725',
        'total_solicitado_centavos' => 100,
    ]);
    $dataFutura = now()->addYear()->toDateString();

    Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create([
        'valor_centavos' => 50000,
        'numero_comprovante' => '000123',
        'data_despesa' => $dataFutura,
    ]);
    Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create([
        'valor_centavos' => 70001,
        'numero_comprovante' => '000123',
        'data_despesa' => $dataFutura,
    ]);

    $this->actingAs($solicitacao->usuario);
    $confirmada = app(SolicitacaoReembolsoService::class)->confirmar(new ConfirmarSolicitacaoDTO(
        usuarioId: $solicitacao->usuario_id,
        protocolo: $solicitacao->protocolo,
    ));

    expect($confirmada)->toBeTrue();
    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'situacao' => SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO->value,
        'etapa_atual' => EtapaSolicitacao::REVISAO->value,
        'ciclo_processamento' => 1,
        'enviada_em' => $agora->toDateTimeString(),
        'total_solicitado_centavos' => 120001,
        'total_aprovado_centavos' => null,
        'total_reprovado_centavos' => null,
        'quantidade_aprovada' => null,
        'quantidade_reprovada' => null,
        'concluida_em' => null,
    ]);
    expect($solicitacao->despesas()->whereNull('resultado')->count())->toBe(2);
    $this->assertDatabaseMissing('tentativas_processamento', ['solicitacao_reembolso_id' => $solicitacao->id]);

    $this->travelBack();
});

test('confirmações repetidas não alteram o protocolo, a data ou o ciclo do envio', function () {
    $agora = now()->startOfSecond();
    $this->travelTo($agora);
    $solicitacao = SolicitacaoReembolso::factory()->create([
        'etapa_atual' => EtapaSolicitacao::REVISAO,
        'cpf' => '52998224725',
    ]);
    $despesa = Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create(['valor_centavos' => 2500]);
    $dados = new ConfirmarSolicitacaoDTO($solicitacao->usuario_id, $solicitacao->protocolo);
    $this->actingAs($solicitacao->usuario);

    $service = app(SolicitacaoReembolsoService::class);
    expect($service->confirmar($dados))->toBeTrue();

    $this->travel(2)->minutes();
    expect($service->confirmar($dados))->toBeFalse();

    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'protocolo' => $solicitacao->protocolo,
        'situacao' => SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO->value,
        'enviada_em' => $agora->toDateTimeString(),
        'ciclo_processamento' => 1,
        'total_solicitado_centavos' => 2500,
    ]);
    $this->assertModelExists($despesa);
    expect($solicitacao->despesas()->count())->toBe(1);

    $this->travelBack();
});

test('repetir a confirmação de uma solicitação em processamento ou concluída preserva sua situação e ciclo', function (SituacaoSolicitacao $situacao) {
    $solicitacao = SolicitacaoReembolso::factory()->create([
        'etapa_atual' => EtapaSolicitacao::REVISAO,
        'situacao' => $situacao,
        'ciclo_processamento' => 2,
        'enviada_em' => now()->subDay()->startOfSecond(),
    ]);
    $this->actingAs($solicitacao->usuario);

    $confirmada = app(SolicitacaoReembolsoService::class)->confirmar(
        new ConfirmarSolicitacaoDTO($solicitacao->usuario_id, $solicitacao->protocolo),
    );

    expect($confirmada)->toBeFalse();
    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'situacao' => $situacao->value,
        'ciclo_processamento' => 2,
        'enviada_em' => $solicitacao->enviada_em->toDateTimeString(),
    ]);
})->with([
    SituacaoSolicitacao::PROCESSANDO,
    SituacaoSolicitacao::PROCESSADA,
    SituacaoSolicitacao::FALHA,
]);

test('bloqueia alterações no wizard depois de confirmar a solicitação', function () {
    $solicitacao = SolicitacaoReembolso::factory()->create([
        'etapa_atual' => EtapaSolicitacao::REVISAO,
        'cpf' => '52998224725',
    ]);
    $despesa = Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create();
    $this->actingAs($solicitacao->usuario);

    app(SolicitacaoReembolsoService::class)->confirmar(
        new ConfirmarSolicitacaoDTO($solicitacao->usuario_id, $solicitacao->protocolo),
    );

    $this->post(route('solicitacoes.salvar-identificacao', $solicitacao->protocolo), [
        'acao' => 'salvar',
        'nome_solicitante' => 'Nome alterado',
    ])->assertForbidden();

    $this->post(route('solicitacoes.salvar-despesas', $solicitacao->protocolo), [
        'acao' => 'salvar',
        'despesas' => [],
    ])->assertForbidden();

    $this->get(route('solicitacoes.revisao', $solicitacao->protocolo))
        ->assertForbidden();

    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'nome_solicitante' => $solicitacao->nome_solicitante,
        'situacao' => SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO->value,
    ]);
    $this->assertModelExists($despesa);
});

test('exige que a solicitação esteja na etapa de revisão antes da confirmação', function () {
    $solicitacao = SolicitacaoReembolso::factory()->create([
        'etapa_atual' => EtapaSolicitacao::DESPESAS,
        'cpf' => '52998224725',
    ]);
    Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create();
    $this->actingAs($solicitacao->usuario);

    expect(fn () => app(SolicitacaoReembolsoService::class)->confirmar(
        new ConfirmarSolicitacaoDTO($solicitacao->usuario_id, $solicitacao->protocolo),
    ))->toThrow(ValidationException::class, 'Conclua as etapas do formulário antes de confirmar a solicitação.');

    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'situacao' => SituacaoSolicitacao::RASCUNHO->value,
        'enviada_em' => null,
        'ciclo_processamento' => 0,
    ]);
});

test('revalida todos os campos da identificação persistida antes de confirmar', function (array $alteracoes, string $campo) {
    $solicitacao = SolicitacaoReembolso::factory()->create(array_replace([
        'etapa_atual' => EtapaSolicitacao::REVISAO,
        'cpf' => '52998224725',
    ], $alteracoes));
    Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create();
    $this->actingAs($solicitacao->usuario);

    try {
        app(SolicitacaoReembolsoService::class)->confirmar(
            new ConfirmarSolicitacaoDTO($solicitacao->usuario_id, $solicitacao->protocolo),
        );
        $this->fail('A confirmação deveria rejeitar a identificação inválida.');
    } catch (ValidationException $excecao) {
        expect($excecao->errors())->toHaveKey($campo);
    }

    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'situacao' => SituacaoSolicitacao::RASCUNHO->value,
        'enviada_em' => null,
        'ciclo_processamento' => 0,
    ]);
})->with([
    'nome ausente' => [['nome_solicitante' => null], 'nome_solicitante'],
    'CPF inválido' => [['cpf' => '11111111111'], 'cpf'],
    'e-mail inválido' => [['email' => 'email-invalido'], 'email'],
    'departamento ausente' => [['departamento' => ' '], 'departamento'],
    'justificativa ausente' => [['justificativa' => null], 'justificativa'],
]);

test('impede confirmar uma solicitação sem despesas', function () {
    $solicitacao = SolicitacaoReembolso::factory()->create([
        'etapa_atual' => EtapaSolicitacao::REVISAO,
        'cpf' => '52998224725',
    ]);
    $this->actingAs($solicitacao->usuario);

    expect(fn () => app(SolicitacaoReembolsoService::class)->confirmar(
        new ConfirmarSolicitacaoDTO($solicitacao->usuario_id, $solicitacao->protocolo),
    ))->toThrow(ValidationException::class, 'Adicione pelo menos uma despesa para confirmar a solicitação.');

    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'situacao' => SituacaoSolicitacao::RASCUNHO->value,
        'enviada_em' => null,
    ]);
});

test('rejeita uma despesa incompleta mesmo quando a solicitação contém outras despesas válidas', function (array $alteracoes, string $campo) {
    $solicitacao = SolicitacaoReembolso::factory()->create([
        'etapa_atual' => EtapaSolicitacao::REVISAO,
        'cpf' => '52998224725',
    ]);
    Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create();
    Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create($alteracoes);
    $this->actingAs($solicitacao->usuario);

    try {
        app(SolicitacaoReembolsoService::class)->confirmar(
            new ConfirmarSolicitacaoDTO($solicitacao->usuario_id, $solicitacao->protocolo),
        );
        $this->fail('A confirmação deveria rejeitar a despesa incompleta.');
    } catch (ValidationException $excecao) {
        expect($excecao->errors())->toHaveKey('despesas.1.'.$campo);
    }

    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'situacao' => SituacaoSolicitacao::RASCUNHO->value,
        'enviada_em' => null,
        'ciclo_processamento' => 0,
    ]);
})->with([
    'categoria ausente' => [['categoria_id' => null], 'categoria_id'],
    'descrição ausente' => [['descricao' => null], 'descricao'],
    'data ausente' => [['data_despesa' => null], 'data_despesa'],
    'valor ausente' => [['valor_centavos' => null], 'valor_centavos'],
    'comprovante ausente' => [['numero_comprovante' => null], 'numero_comprovante'],
]);

test('impede confirmar total solicitado acima da capacidade de armazenamento', function () {
    $solicitacao = SolicitacaoReembolso::factory()->create([
        'etapa_atual' => EtapaSolicitacao::REVISAO,
        'cpf' => '52998224725',
        'total_solicitado_centavos' => 100,
    ]);
    Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create(['valor_centavos' => 999999999999]);
    Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create(['valor_centavos' => 1]);
    $this->actingAs($solicitacao->usuario);

    expect(fn () => app(SolicitacaoReembolsoService::class)->confirmar(
        new ConfirmarSolicitacaoDTO($solicitacao->usuario_id, $solicitacao->protocolo),
    ))->toThrow(ValidationException::class);

    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'situacao' => SituacaoSolicitacao::RASCUNHO->value,
        'total_solicitado_centavos' => 100,
        'enviada_em' => null,
    ]);
});

test('impede que outro usuário confirme a solicitação do titular', function () {
    $solicitacao = SolicitacaoReembolso::factory()->create([
        'etapa_atual' => EtapaSolicitacao::REVISAO,
        'cpf' => '52998224725',
    ]);
    Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create();
    $outroUsuario = User::factory()->create();
    $this->actingAs($outroUsuario);
    $service = app(SolicitacaoReembolsoService::class);

    expect(fn () => $service->confirmar(
        new ConfirmarSolicitacaoDTO($outroUsuario->id, $solicitacao->protocolo),
    ))->toThrow(ModelNotFoundException::class);

    expect(fn () => $service->confirmar(
        new ConfirmarSolicitacaoDTO($solicitacao->usuario_id, $solicitacao->protocolo),
    ))->toThrow(AuthorizationException::class);

    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'situacao' => SituacaoSolicitacao::RASCUNHO->value,
        'enviada_em' => null,
    ]);
});
