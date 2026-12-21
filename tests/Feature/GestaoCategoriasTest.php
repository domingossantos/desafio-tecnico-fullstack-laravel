<?php

use App\Enums\EtapaSolicitacao;
use App\Models\CategoriaDespesa;
use App\Models\Despesa;
use App\Models\SolicitacaoReembolso;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

pest()->use(DatabaseTransactions::class);

test('visitante não pode criar, editar ou excluir categorias', function () {
    $categoria = CategoriaDespesa::factory()->create();
    $nome = 'Categoria '.Str::ulid();

    $this->post(route('categorias.cadastrar'), ['nome' => $nome])
        ->assertRedirect(route('login'));

    $this->patch(route('categorias.atualizar', $categoria->id), ['nome' => $nome])
        ->assertRedirect(route('login'));

    $this->delete(route('categorias.excluir', $categoria->id))
        ->assertRedirect(route('login'));

    $this->assertDatabaseMissing('categorias_despesa', ['nome' => $nome]);
    $this->assertDatabaseHas('categorias_despesa', [
        'id' => $categoria->id,
        'nome' => $categoria->nome,
    ]);
});

test('usuário cadastra categoria normalizada e ela fica disponível no catálogo compartilhado', function () {
    $usuario = User::factory()->create();
    $nome = 'Estacionamento '.Str::ulid();
    $solicitacao = SolicitacaoReembolso::factory()->create([
        'etapa_atual' => EtapaSolicitacao::DESPESAS,
    ]);
    $rota = route('solicitacoes.despesas', $solicitacao->protocolo);

    $this->actingAs($usuario)
        ->post(route('categorias.cadastrar'), ['nome' => "  {$nome}  "])
        ->assertRedirect();

    $categoria = CategoriaDespesa::where('nome', $nome)->sole();

    $this->actingAs($solicitacao->usuario)
        ->get($rota)
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('solicitacoes/despesas')
            ->where('categorias', fn ($catalogo) => collect($catalogo)->contains([
                'id' => $categoria->id,
                'nome' => $nome,
                'em_uso' => false,
            ]))
        );
});

test('recusa nomes inválidos no cadastro de categorias', function (mixed $nome) {
    $usuario = User::factory()->create();

    $this->actingAs($usuario)
        ->post(route('categorias.cadastrar'), ['nome' => $nome])
        ->assertSessionHasErrors('nome');
})->with([
    'vazio' => [''],
    'espaços' => ['   '],
    'acima de cem caracteres' => [str_repeat('a', 101)],
    'valor não textual' => [['Categoria']],
]);

test('impede cadastrar nome duplicado ignorando caixa e espaços nas extremidades', function () {
    $usuario = User::factory()->create();
    $categoria = CategoriaDespesa::factory()->create();
    $nomeDuplicado = ' '.mb_strtoupper($categoria->nome).' ';

    $this->actingAs($usuario)
        ->post(route('categorias.cadastrar'), ['nome' => $nomeDuplicado])
        ->assertSessionHasErrors(['nome' => 'Já existe uma categoria com esse nome.']);

    $this->assertDatabaseHas('categorias_despesa', [
        'id' => $categoria->id,
        'nome' => $categoria->nome,
    ]);
});

test('permite alterar nome de categoria sem despesas vinculadas', function () {
    $usuario = User::factory()->create();
    $categoria = CategoriaDespesa::factory()->create();
    $novoNome = 'Categoria '.Str::ulid();

    $this->actingAs($usuario)
        ->patch(route('categorias.atualizar', $categoria->id), ['nome' => "  {$novoNome}  "])
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('categorias_despesa', [
        'id' => $categoria->id,
        'nome' => $novoNome,
    ]);
});

test('impede renomear categoria para nome utilizado por outra categoria', function () {
    $usuario = User::factory()->create();
    $categoria = CategoriaDespesa::factory()->create();
    $outraCategoria = CategoriaDespesa::factory()->create();

    $this->actingAs($usuario)
        ->patch(route('categorias.atualizar', $categoria->id), [
            'nome' => mb_strtoupper($outraCategoria->nome),
        ])
        ->assertSessionHasErrors(['nome' => 'Já existe uma categoria com esse nome.']);

    $this->assertDatabaseHas('categorias_despesa', [
        'id' => $categoria->id,
        'nome' => $categoria->nome,
    ]);
});

test('permite excluir categoria sem despesas vinculadas', function () {
    $usuario = User::factory()->create();
    $categoria = CategoriaDespesa::factory()->create();

    $this->actingAs($usuario)
        ->delete(route('categorias.excluir', $categoria->id))
        ->assertSessionHasNoErrors();

    $this->assertModelMissing($categoria);
});

test('categoria referenciada por despesa de outro usuário aparece em uso e tem edição e exclusão bloqueadas', function () {
    $categoria = CategoriaDespesa::factory()->create();
    $despesa = Despesa::factory()->for($categoria, 'categoria')->create();
    $solicitacao = SolicitacaoReembolso::factory()->create([
        'etapa_atual' => EtapaSolicitacao::DESPESAS,
    ]);
    $rota = route('solicitacoes.despesas', $solicitacao->protocolo);

    $this->actingAs($solicitacao->usuario)
        ->get($rota)
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->where('categorias', fn ($catalogo) => collect($catalogo)->contains([
                'id' => $categoria->id,
                'nome' => $categoria->nome,
                'em_uso' => true,
            ]))
        );

    $this->from($rota)
        ->patch(route('categorias.atualizar', $categoria->id), ['nome' => 'Novo nome'])
        ->assertRedirect($rota)
        ->assertSessionHasErrors(['categoria' => 'Esta categoria está sendo utilizada em despesas e não pode ser alterada.']);

    $this->from($rota)
        ->delete(route('categorias.excluir', $categoria->id))
        ->assertRedirect($rota)
        ->assertSessionHasErrors(['categoria' => 'Esta categoria está sendo utilizada em despesas e não pode ser excluída.']);

    $this->assertDatabaseHas('categorias_despesa', [
        'id' => $categoria->id,
        'nome' => $categoria->nome,
    ]);
    $this->assertDatabaseHas('despesas', [
        'id' => $despesa->id,
        'categoria_id' => $categoria->id,
    ]);
});

test('categoria volta a permitir edição e exclusão após remover a última despesa vinculada', function () {
    $usuario = User::factory()->create();
    $categoria = CategoriaDespesa::factory()->create();
    $despesa = Despesa::factory()->for($categoria, 'categoria')->create();
    $despesa->delete();

    $this->actingAs($usuario)
        ->patch(route('categorias.atualizar', $categoria->id), ['nome' => 'Categoria '.Str::ulid()])
        ->assertSessionHasNoErrors();

    $this->delete(route('categorias.excluir', $categoria->id))
        ->assertSessionHasNoErrors();

    $this->assertModelMissing($categoria);
});

test('exclui somente a categoria identificada na rota mesmo quando o corpo contém outro identificador', function () {
    $usuario = User::factory()->create();
    $categoria = CategoriaDespesa::factory()->create();
    $outraCategoria = CategoriaDespesa::factory()->create();

    $this->actingAs($usuario)
        ->delete(route('categorias.excluir', $categoria->id), [
            'categoria_id' => $outraCategoria->id,
        ])
        ->assertSessionHasNoErrors();

    $this->assertModelMissing($categoria);
    $this->assertModelExists($outraCategoria);
});

test('rejeita identificadores inválidos na exclusão de categoria', function (string $categoriaId) {
    $usuario = User::factory()->create();

    $this->actingAs($usuario)
        ->delete(route('categorias.excluir', $categoriaId))
        ->assertSessionHasErrors('categoria_id');
})->with(['0', '9223372036854775808']);

test('retorna 404 ao tentar excluir categoria que não existe', function () {
    $usuario = User::factory()->create();
    $categoria = CategoriaDespesa::factory()->create();
    $categoriaId = $categoria->id;
    $categoria->delete();

    $this->actingAs($usuario)
        ->delete(route('categorias.excluir', $categoriaId))
        ->assertNotFound();
});

test('atualiza somente a categoria identificada na rota mesmo quando o corpo contém outro identificador', function () {
    $usuario = User::factory()->create();
    $categoria = CategoriaDespesa::factory()->create();
    $outraCategoria = CategoriaDespesa::factory()->create();
    $novoNome = 'Categoria '.Str::ulid();

    $this->actingAs($usuario)
        ->patch(route('categorias.atualizar', $categoria->id), [
            'categoria_id' => $outraCategoria->id,
            'nome' => $novoNome,
        ])
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('categorias_despesa', [
        'id' => $categoria->id,
        'nome' => $novoNome,
    ]);
    $this->assertDatabaseHas('categorias_despesa', [
        'id' => $outraCategoria->id,
        'nome' => $outraCategoria->nome,
    ]);
});

test('rejeita identificadores inválidos na atualização de categoria', function (string $categoriaId) {
    $usuario = User::factory()->create();

    $this->actingAs($usuario)
        ->patch(route('categorias.atualizar', $categoriaId), ['nome' => 'Novo nome'])
        ->assertSessionHasErrors('categoria_id');
})->with(['0', '9223372036854775808']);

test('rejeita nome vazio na atualização e preserva a categoria', function () {
    $usuario = User::factory()->create();
    $categoria = CategoriaDespesa::factory()->create();

    $this->actingAs($usuario)
        ->patch(route('categorias.atualizar', $categoria->id), ['nome' => ''])
        ->assertSessionHasErrors('nome');

    $this->assertDatabaseHas('categorias_despesa', [
        'id' => $categoria->id,
        'nome' => $categoria->nome,
    ]);
});

test('retorna 404 ao tentar atualizar categoria que não existe', function () {
    $usuario = User::factory()->create();
    $categoria = CategoriaDespesa::factory()->create();
    $categoriaId = $categoria->id;
    $categoria->delete();

    $this->actingAs($usuario)
        ->patch(route('categorias.atualizar', $categoriaId), ['nome' => 'Novo nome'])
        ->assertNotFound();
});
