<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\ReimbursementRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Validação de entrada dos endpoints (FormRequests em app/Http/Requests).
 * Cada teste diz qual campo foi recusado (422) e que o que está certo passa.
 */
class FormRequestsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private ReimbursementRequest $request;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
        $this->request = ReimbursementRequest::create(['user_id' => $this->user->id]);
    }

    /** Campos com erro de validação da resposta (lista vazia se não houve 422). */
    private function errors(TestResponse $response): array
    {
        return $response->status() === 422 ? array_keys($response->json('errors')) : [];
    }

    private function fetch(string $url, array $query = []): TestResponse
    {
        return $this->getJson($url . '?' . http_build_query($query));
    }

    // ------------------------------------------------------------ perPage / período (GET)

    public static function listagens(): array
    {
        return ['usuários' => ['/users'], 'departamentos' => ['/departments'], 'despesas' => ['/expenses'], 'solicitações' => ['/reimbursements']];
    }

    private function listing(string $url, array $filters): TestResponse
    {
        if ($url === '/expenses') {
            $filters += ['reimbursement_request_id' => $this->request->id];
        }

        return $this->fetch($url, $filters);
    }

    #[DataProvider('listagens')]
    public function test_get_valida_perpage(string $url): void
    {
        foreach (['abc', '0', '-1', '101', '2.5', ['1']] as $invalid) {
            $this->assertSame(['perPage'], $this->errors($this->listing($url, ['perPage' => $invalid])), json_encode($invalid));
        }
        foreach ([1, '1', 50, '100'] as $valid) {
            $this->listing($url, ['perPage' => $valid])->assertOk();
        }
    }

    #[DataProvider('listagens')]
    public function test_get_valida_periodos(string $url): void
    {
        foreach (['created_at', 'updated_at'] as $field) {
            $this->assertSame([$field], $this->errors($this->listing($url, [$field => 'ontem'])));
            $this->assertSame([$field], $this->errors($this->listing($url, [$field => ['2026-12-01']])));
            $this->assertContains("{$field}.0", $this->errors($this->listing($url, [$field => ['x', '2026-12-01']])));
            $this->listing($url, [$field => ['2026-12-01', '2026-12-31']])->assertOk();
        }
    }

    #[DataProvider('listagens')]
    public function test_get_aceita_filtro_vazio(string $url): void
    {
        $this->listing($url, [])->assertOk();
    }

    // ------------------------------------------------------------ solicitação

    public function test_solicitacao_get_valida_status_e_conclusao(): void
    {
        $this->assertSame(['status'], $this->errors($this->fetch('/reimbursements', ['status' => 'qualquer'])));
        foreach (['draft', 'pending', 'processing', 'processed', 'failed'] as $status) {
            $this->fetch('/reimbursements', ['status' => $status])->assertOk();
        }
        $this->assertSame(['processed_at'], $this->errors($this->fetch('/reimbursements', ['processed_at' => 'hoje'])));
        $this->fetch('/reimbursements', ['processed_at' => ['2026-12-01', '2026-12-02']])->assertOk();
    }

    public function test_solicitacao_post_aceita_rascunho_vazio_e_valida_departamento(): void
    {
        $this->postJson('/reimbursements', [])->assertCreated();
        $this->assertSame(['department_id'], $this->errors($this->postJson('/reimbursements', ['department_id' => 9999])));
    }

    public function test_solicitacao_put_proibe_dono_situacao_e_resultado(): void
    {
        $url = "/reimbursements/{$this->request->id}";

        $this->putJson($url, ['justification' => 'ok'])->assertOk();
        foreach (['user_id' => 1, 'status' => 'processed', 'total_requested' => '1.00', 'total_approved' => '1.00',
            'total_rejected' => '1.00', 'approved_count' => 1, 'rejected_count' => 1, 'processed_at' => '2026-12-01'] as $field => $value) {
            $this->assertSame([$field], $this->errors($this->putJson($url, [$field => $value])), $field);
        }
    }

    // ------------------------------------------------------------ despesa

    public function test_despesa_get_exige_a_solicitacao(): void
    {
        $this->assertSame(['reimbursement_request_id'], $this->errors($this->fetch('/expenses')));
        $this->assertSame(['reimbursement_request_id'], $this->errors($this->fetch('/expenses', ['reimbursement_request_id' => 'abc'])));
        $this->fetch('/expenses', ['reimbursement_request_id' => $this->request->id])->assertOk();
    }

    public function test_despesa_put_nao_move_a_despesa_de_solicitacao(): void
    {
        $id = $this->postJson('/expenses', $this->expense())->assertCreated()->json('id');

        $this->assertSame(['reimbursement_request_id'], $this->errors($this->putJson("/expenses/{$id}", ['reimbursement_request_id' => $this->request->id])));
        $this->putJson("/expenses/{$id}", ['category' => 'Material'])->assertOk();
    }

    private function expense(array $overrides = []): array
    {
        return $overrides + [
            'reimbursement_request_id' => $this->request->id, 'category' => 'Transporte', 'description' => 'B',
            'expense_date' => '2026-12-01', 'amount' => '10.00', 'receipt_number' => 'N1',
        ];
    }

    public function test_categoria_da_despesa_precisa_ser_uma_das_listadas(): void
    {
        $id = $this->postJson('/expenses', $this->expense())->assertCreated()->json('id');

        // cada categoria do enum é aceita
        foreach (\App\Enums\CategoryExpenses::cases() as $category) {
            $this->postJson('/expenses', $this->expense(['category' => $category->value, 'receipt_number' => $category->name]))->assertCreated();
        }

        // texto livre, vazio e tipo errado são recusados no cadastro, na edição e no filtro
        foreach (['Viagem', 'transporte', '', ['Transporte']] as $invalid) {
            $this->assertSame(['category'], $this->errors($this->postJson('/expenses', $this->expense(['category' => $invalid]))), json_encode($invalid));
            $this->assertSame(['category'], $this->errors($this->putJson("/expenses/{$id}", ['category' => $invalid])), json_encode($invalid));
        }
        $this->assertSame(['category'], $this->errors($this->fetch('/expenses', ['reimbursement_request_id' => $this->request->id, 'category' => 'Viagem'])));
        $this->assertSame('Selecione uma categoria válida.', $this->postJson('/expenses', $this->expense(['category' => 'Viagem']))->json('errors.category.0'));

        $this->fetch('/expenses', ['reimbursement_request_id' => $this->request->id, 'category' => 'Material'])->assertOk();
    }

    public function test_wizard_oferece_as_categorias_em_um_select(): void
    {
        $page = $this->get('/app/reimbursements/new')->assertOk();

        $page->assertSee('<select id="category"', false);
        foreach (\App\Enums\CategoryExpenses::cases() as $category) {
            $page->assertSee('<option value="'.$category->value.'">', false);
        }
    }

    public function test_despesa_post_exige_campos_e_valor_valido(): void
    {
        $this->postJson('/expenses', $this->expense())->assertCreated();
        $this->assertEqualsCanonicalizing(
            ['reimbursement_request_id', 'category', 'description', 'expense_date', 'amount', 'receipt_number'],
            $this->errors($this->postJson('/expenses', []))
        );
        foreach (['0', '-1', '1.999', 'abc', '99999999999999'] as $amount) {
            $this->assertSame(['amount'], $this->errors($this->postJson('/expenses', $this->expense(['amount' => $amount]))), $amount);
        }
        $this->assertSame(['expense_date'], $this->errors($this->postJson('/expenses', $this->expense(['expense_date' => 'amanhã']))));
    }

    public function test_despesa_nao_aplica_regras_de_reprovacao_no_cadastro(): void
    {
        $this->postJson('/expenses', $this->expense([
            'expense_date' => now()->addYear()->toDateString(), // data futura
            'amount' => '99999.00',                              // acima de R$ 500
            'receipt_number' => 'REPETIDO',
        ]))->assertCreated();
    }

    // ------------------------------------------------------------ usuário

    private function user(array $overrides = []): array
    {
        return $overrides + ['name' => 'Ana', 'email' => 'ana@x.com', 'cpf' => '529.982.247-25', 'password' => 'senha-forte-123'];
    }

    public function test_usuario_post_exige_senha_e_cpf_valido(): void
    {
        $this->postJson('/users', $this->user())->assertCreated(); // CPF com máscara é aceito
        $this->assertEqualsCanonicalizing(['name', 'email', 'cpf', 'password'], $this->errors($this->postJson('/users', [])));
        $this->assertSame(['password'], $this->errors($this->postJson('/users', $this->user(['email' => 'b@x.com', 'cpf' => '111.444.777-35', 'password' => 'curta']))));
        $this->assertSame(['cpf'], $this->errors($this->postJson('/users', $this->user(['email' => 'c@x.com', 'cpf' => '111.111.111-11']))));
        $this->assertSame(['email'], $this->errors($this->postJson('/users', $this->user(['email' => 'não-é-email', 'cpf' => '111.444.777-35']))));
    }

    public function test_usuario_exige_email_e_cpf_unicos_e_ignora_o_proprio_no_put(): void
    {
        $this->user->update(['email' => 'dup@x.com', 'cpf' => '52998224725']);

        $this->assertSame(['email'], $this->errors($this->postJson('/users', $this->user(['email' => 'dup@x.com', 'cpf' => '111.444.777-35']))));
        $this->assertSame(['cpf'], $this->errors($this->postJson('/users', $this->user(['email' => 'novo@x.com', 'cpf' => '529.982.247-25']))));

        // PUT do próprio usuário com os mesmos e-mail/CPF é permitido
        $this->putJson("/users/{$this->user->id}", ['email' => 'dup@x.com', 'cpf' => '52998224725'])->assertOk();

        // mas não com os de outro usuário
        User::factory()->create(['email' => 'outro@x.com', 'cpf' => '11144477735']);
        $this->assertEqualsCanonicalizing(['email', 'cpf'], $this->errors($this->putJson("/users/{$this->user->id}", ['email' => 'outro@x.com', 'cpf' => '11144477735'])));
    }

    // ------------------------------------------------------------ departamento

    public function test_departamento_exige_nome_unico(): void
    {
        $dept = Department::create(['name' => 'TI']);

        $this->assertSame(['name'], $this->errors($this->postJson('/departments', [])));
        $this->assertSame(['name'], $this->errors($this->postJson('/departments', ['name' => 'TI'])));
        $this->postJson('/departments', ['name' => 'RH'])->assertCreated();
        $this->putJson("/departments/{$dept->id}", ['name' => 'TI'])->assertOk();
    }
}
