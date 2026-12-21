<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Expense;
use App\Models\ReimbursementRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * RF06: listagem com filtros (status, período), paginação e consulta repetida (polling).
 */
class ListingTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    /** Cria uma solicitação direto no banco, com status e datas definidos. */
    private function makeRequest(string $status, string $createdAt, ?User $owner = null, ?string $processedAt = null): ReimbursementRequest
    {
        $request = ReimbursementRequest::create(['user_id' => ($owner ?? $this->user)->id]);
        $request->forceFill([
            'status' => $status,
            'created_at' => $createdAt,
            'processed_at' => $processedAt,
        ])->save();

        return $request;
    }

    public function test_lista_apenas_as_solicitacoes_do_usuario(): void
    {
        $this->makeRequest('draft', '2026-12-01 10:00:00');
        $this->makeRequest('draft', '2026-12-01 10:00:00', User::factory()->create());

        $this->getJson('/reimbursements')->assertOk()->assertJsonCount(1);
    }

    public function test_filtra_por_status(): void
    {
        $this->makeRequest('draft', '2026-12-01 10:00:00');
        $this->makeRequest('pending', '2026-12-01 10:00:00');
        $this->makeRequest('processed', '2026-12-01 10:00:00');
        $this->makeRequest('processed', '2026-12-02 10:00:00');

        $this->getJson('/reimbursements?status=processed')->assertOk()->assertJsonCount(2)
            ->assertJsonPath('0.status', 'processed');
        $this->getJson('/reimbursements?status=failed')->assertOk()->assertJsonCount(0);
    }

    public function test_rejeita_status_invalido(): void
    {
        $this->getJson('/reimbursements?status=qualquer')->assertStatus(422)->assertJsonValidationErrors(['status']);
    }

    public function test_filtra_por_periodo_de_criacao(): void
    {
        $this->makeRequest('draft', '2026-11-30 23:59:59');
        $inside = $this->makeRequest('draft', '2026-12-05 12:00:00');
        $this->makeRequest('draft', '2026-12-11 00:00:01');

        $this->getJson('/reimbursements?created_at[]=2026-12-01 00:00:00&created_at[]=2026-12-10 23:59:59')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $inside->id);
    }

    public function test_filtra_por_periodo_de_conclusao(): void
    {
        $this->makeRequest('pending', '2026-12-01 10:00:00');
        $done = $this->makeRequest('processed', '2026-12-01 10:00:00', null, '2026-12-03 09:00:00');
        $this->makeRequest('processed', '2026-12-01 10:00:00', null, '2026-12-20 09:00:00');

        $this->getJson('/reimbursements?processed_at[]=2026-12-02 00:00:00&processed_at[]=2026-12-04 00:00:00')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $done->id);
    }

    public function test_combina_filtros_de_status_e_periodo(): void
    {
        $this->makeRequest('processed', '2026-12-05 10:00:00');
        $this->makeRequest('draft', '2026-12-05 10:00:00');
        $this->makeRequest('processed', '2026-11-05 10:00:00');

        $this->getJson('/reimbursements?status=processed&created_at[]=2026-12-01&created_at[]=2026-12-31')
            ->assertOk()->assertJsonCount(1);
    }

    public function test_rejeita_periodo_malformado(): void
    {
        $this->getJson('/reimbursements?created_at[]=2026-12-01')->assertStatus(422)->assertJsonValidationErrors(['created_at']);
        $this->getJson('/reimbursements?created_at=ontem')->assertStatus(422)->assertJsonValidationErrors(['created_at']);
        $this->getJson('/reimbursements?created_at[]=x&created_at[]=y')->assertStatus(422);
    }

    public function test_pagina_os_resultados(): void
    {
        foreach (range(1, 12) as $i) {
            $this->makeRequest('draft', '2026-12-01 10:00:00');
        }

        $page1 = $this->getJson('/reimbursements?perPage=5')->assertOk();
        $page1->assertJsonPath('per_page', 5)->assertJsonPath('total', 12)->assertJsonPath('last_page', 3);
        $this->assertCount(5, $page1->json('data'));

        $page3 = $this->getJson('/reimbursements?perPage=5&page=3')->assertOk();
        $this->assertCount(2, $page3->json('data'));
    }

    public function test_sem_perpage_devolve_todos_sem_paginar(): void
    {
        foreach (range(1, 12) as $i) {
            $this->makeRequest('draft', '2026-12-01 10:00:00');
        }

        $this->getJson('/reimbursements')->assertOk()->assertJsonCount(12);
    }

    #[DataProvider('perPageInvalido')]
    public function test_rejeita_perpage_invalido_em_todas_as_listagens(string $perPage): void
    {
        $request = $this->makeRequest('draft', '2026-12-01 10:00:00');

        foreach (['/reimbursements', "/expenses?reimbursement_request_id={$request->id}", '/departments', '/users'] as $url) {
            $separator = str_contains($url, '?') ? '&' : '?';
            $this->getJson("{$url}{$separator}perPage={$perPage}")
                ->assertStatus(422)
                ->assertJsonValidationErrors(['perPage']);
        }
    }

    public static function perPageInvalido(): array
    {
        return ['texto' => ['abc'], 'zero' => ['0'], 'negativo' => ['-5'], 'acima do limite' => ['101'], 'decimal' => ['2.5']];
    }

    public function test_aceita_perpage_valido_em_todas_as_listagens(): void
    {
        $request = $this->makeRequest('draft', '2026-12-01 10:00:00');

        foreach (['/reimbursements', "/expenses?reimbursement_request_id={$request->id}", '/departments', '/users'] as $url) {
            $separator = str_contains($url, '?') ? '&' : '?';
            $this->getJson("{$url}{$separator}perPage=10")->assertOk()->assertJsonPath('per_page', 10);
        }
    }

    public function test_rejeita_periodo_invalido_nas_demais_listagens(): void
    {
        foreach (['/departments', '/users'] as $url) {
            $this->getJson("{$url}?created_at=ontem")->assertStatus(422)->assertJsonValidationErrors(['created_at']);
            $this->getJson("{$url}?updated_at[]=x&updated_at[]=y")->assertStatus(422);
        }
    }

    public function test_consulta_repetida_reflete_a_mudanca_de_status_para_o_polling(): void
    {
        $request = $this->makeRequest('pending', '2026-12-01 10:00:00');

        $this->getJson('/reimbursements?status=pending')->assertOk()->assertJsonCount(1);
        $this->getJson("/reimbursements/{$request->id}")->assertOk()->assertJsonPath('status', 'pending');

        $request->forceFill(['status' => 'processed', 'processed_at' => now()])->save();

        $this->getJson("/reimbursements/{$request->id}")->assertOk()
            ->assertJsonPath('status', 'processed')
            ->assertJsonPath('processed_at', fn ($value) => $value !== null);
        $this->getJson('/reimbursements?status=pending')->assertOk()->assertJsonCount(0);
    }

    public function test_valores_de_tipo_errado_dao_422_e_nunca_500(): void
    {
        $request = $this->makeRequest('draft', '2026-12-01 10:00:00');
        $id = $request->id;

        $gets = [
            '/reimbursements?status[]=x', '/reimbursements?department_id=abc', '/reimbursements?department_id[]=1',
            '/expenses?reimbursement_request_id=abc', "/expenses?reimbursement_request_id={$id}&category[]=x",
            '/users?name[]=x', '/users?cpf[]=1', '/departments?name[]=x',
        ];
        foreach ($gets as $url) {
            $this->assertLessThan(500, $this->getJson($url)->status(), "GET $url");
        }

        $posts = [
            ['/reimbursements', ['justification' => ['x']]], ['/reimbursements', ['department_id' => 'abc']],
            ['/expenses', ['reimbursement_request_id' => 'abc']], ['/expenses', ['reimbursement_request_id' => $id, 'category' => ['x']]],
            ['/departments', ['name' => ['x']]], ['/users', ['name' => ['x'], 'email' => 'a@a.com']],
        ];
        foreach ($posts as [$url, $body]) {
            $this->postJson($url, $body)->assertStatus(422);
        }
    }

    public function test_resposta_da_listagem_traz_os_campos_do_rf06(): void
    {
        $request = $this->makeRequest('processed', '2026-12-01 10:00:00', null, '2026-12-01 11:00:00');
        $request->forceFill(['total_requested' => '1350.00'])->save();

        $this->getJson('/reimbursements')->assertOk()->assertJsonStructure([
            ['id', 'created_at', 'total_requested', 'status', 'processed_at'],
        ]);
    }

    public function test_lista_despesas_de_uma_solicitacao_com_filtro_de_valor(): void
    {
        $request = $this->makeRequest('draft', '2026-12-01 10:00:00');
        foreach (['100.00', '300.00', '700.00'] as $i => $amount) {
            Expense::create([
                'reimbursement_request_id' => $request->id, 'category' => 'Transporte', 'description' => 'x',
                'expense_date' => '2026-12-01', 'amount' => $amount, 'receipt_number' => "N{$i}",
            ]);
        }

        $this->getJson("/expenses?reimbursement_request_id={$request->id}&amount[]=200&amount[]=500")
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.amount', '300.00');
    }
}
