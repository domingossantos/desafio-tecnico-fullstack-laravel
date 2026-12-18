<?php

use App\Models\Expense;
use App\Models\ReimbursementRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

/**
 * Dados válidos da etapa 1.
 */
function requesterData(array $overrides = []): array
{
    return [
        'requester_name' => 'Joana Fictícia',
        'cpf' => '529.982.247-25',
        'email' => 'joana@example.com',
        'department' => 'Comercial',
        'justification' => 'Visita a cliente.',
        ...$overrides,
    ];
}

/**
 * Uma despesa válida da etapa 2.
 */
function formExpense(array $overrides = []): array
{
    return [
        'id' => null,
        'category' => 'transport',
        'description' => 'Táxi até o cliente',
        'spent_on' => '2026-03-01',
        'amount' => '80,00',
        'receipt_number' => 'NF-'.fake()->unique()->numerify('#####'),
        'notes' => '',
        ...$overrides,
    ];
}

/*
|--------------------------------------------------------------------------
| Acesso
|--------------------------------------------------------------------------
*/

test('guests are redirected to login', function () {
    $this->get(route('reimbursements.create'))->assertRedirect(route('login'));
    $this->post(route('reimbursements.store'), requesterData())->assertRedirect(route('login'));
});

test('create page starts on step 1 with the user data', function () {
    $user = User::factory()->create(['name' => 'Joana Fictícia', 'email' => 'joana@example.com']);

    $this->actingAs($user)->get(route('reimbursements.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('reimbursements/form')
            ->where('draft', null)
            ->where('step', 1)
            ->where('requester.requester_name', 'Joana Fictícia')
            ->where('requester.email', 'joana@example.com')
            ->where('requester.cpf', '')
            ->has('expenses', 0)
            ->has('categories', 6)
            ->where('categories.0', ['value' => 'food', 'label' => 'Alimentação'])
        );
});

test('another user cannot open or change a draft', function () {
    $draft = ReimbursementRequest::factory()->create(['department' => 'Comercial']);
    $intruder = User::factory()->create();

    $this->actingAs($intruder)->get(route('reimbursements.edit', $draft))->assertForbidden();
    $this->actingAs($intruder)->put(route('reimbursements.update', $draft), requesterData(['department' => 'Invadido']))->assertForbidden();
    $this->actingAs($intruder)->put(route('reimbursements.expenses.update', $draft), ['expenses' => [formExpense()]])->assertForbidden();

    expect($draft->fresh()->department)->toBe('Comercial')
        ->and($draft->expenses()->count())->toBe(0);
});

test('a request that is no longer a draft cannot be edited', function () {
    $request = ReimbursementRequest::factory()->pending()->create(['department' => 'Comercial']);

    $this->actingAs($request->user)->get(route('reimbursements.edit', $request))->assertForbidden();
    $this->actingAs($request->user)->put(route('reimbursements.update', $request), requesterData(['department' => 'Alterado']))->assertForbidden();
    $this->actingAs($request->user)->put(route('reimbursements.expenses.update', $request), ['expenses' => [formExpense()]])->assertForbidden();

    expect($request->fresh()->department)->toBe('Comercial');
});

/*
|--------------------------------------------------------------------------
| Etapa 1: solicitante
|--------------------------------------------------------------------------
*/

test('step 1 validates the requester data on the server', function (string $field, string $value, string $message) {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->from(route('reimbursements.create'))
        ->post(route('reimbursements.store'), requesterData([$field => $value]))
        ->assertRedirect(route('reimbursements.create'))
        ->assertSessionHasErrors([$field => $message]);

    expect(ReimbursementRequest::count())->toBe(0);
})->with([
    'nome vazio' => ['requester_name', '', 'O campo nome é obrigatório.'],
    'cpf vazio' => ['cpf', '', 'O campo CPF é obrigatório.'],
    'cpf inválido' => ['cpf', '529.982.247-24', 'O CPF informado é inválido.'],
    'cpf repetido' => ['cpf', '111.111.111-11', 'O CPF informado é inválido.'],
    'e-mail inválido' => ['email', 'joana@', 'O campo e-mail deve ser um endereço de e-mail válido.'],
    'departamento vazio' => ['department', '', 'O campo departamento é obrigatório.'],
    'justificativa vazia' => ['justification', '', 'O campo justificativa é obrigatório.'],
]);

test('advancing from step 1 saves the draft and opens its address on step 2', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('reimbursements.store'), requesterData());

    $draft = ReimbursementRequest::sole();

    $response->assertSessionHasNoErrors()
        ->assertRedirect(route('reimbursements.edit', ['reimbursementRequest' => $draft, 'etapa' => 2]));

    expect($draft->user_id)->toBe($user->id)
        ->and($draft->cpf)->toBe('52998224725')
        ->and($draft->department)->toBe('Comercial');
});

test('changing step 1 of an existing draft updates it', function () {
    $draft = ReimbursementRequest::factory()->create(['department' => 'Comercial']);

    $this->actingAs($draft->user)
        ->put(route('reimbursements.update', $draft), requesterData(['department' => 'Marketing']))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('reimbursements.edit', ['reimbursementRequest' => $draft, 'etapa' => 2]));

    expect($draft->fresh()->department)->toBe('Marketing')
        ->and(ReimbursementRequest::count())->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Etapa 2: despesas
|--------------------------------------------------------------------------
*/

test('step 2 requires at least one expense', function () {
    $draft = ReimbursementRequest::factory()->create();

    $this->actingAs($draft->user)
        ->put(route('reimbursements.expenses.update', $draft), ['expenses' => []])
        ->assertSessionHasErrors(['expenses' => 'Adicione pelo menos uma despesa.']);
});

test('step 2 validates each expense on the server', function (string $field, string $value, string $message) {
    $draft = ReimbursementRequest::factory()->create();

    $this->actingAs($draft->user)
        ->put(route('reimbursements.expenses.update', $draft), [
            'expenses' => [formExpense(), formExpense([$field => $value])],
        ])
        ->assertSessionHasErrors(["expenses.1.{$field}" => $message]);

    expect($draft->expenses()->count())->toBe(0);
})->with([
    'categoria vazia' => ['category', '', 'O campo categoria é obrigatório.'],
    'categoria inexistente' => ['category', 'boat', 'O valor selecionado para categoria é inválido.'],
    'descrição vazia' => ['description', '', 'O campo descrição é obrigatório.'],
    'data vazia' => ['spent_on', '', 'O campo data é obrigatório.'],
    'data inválida' => ['spent_on', '31/02/2026', 'O campo data deve estar no formato Y-m-d.'],
    'valor vazio' => ['amount', '', 'O campo valor é obrigatório.'],
    'valor em outro formato' => ['amount', '1,234.56', 'O campo valor deve estar no formato 1.234,56.'],
    'valor com texto' => ['amount', 'dez reais', 'O campo valor deve estar no formato 1.234,56.'],
    'valor zero' => ['amount', '0,00', 'O campo valor deve ser maior que zero.'],
    'comprovante vazio' => ['receipt_number', '', 'O campo comprovante é obrigatório.'],
]);

test('the rejection rules do not block saving the expenses', function () {
    $draft = ReimbursementRequest::factory()->create();

    // Valor acima do limite, data futura e comprovante repetido só são avaliados na análise assíncrona.
    $this->actingAs($draft->user)
        ->put(route('reimbursements.expenses.update', $draft), ['expenses' => [
            formExpense(['amount' => '9.999,99', 'spent_on' => now()->addYear()->format('Y-m-d'), 'receipt_number' => 'NF-1']),
            formExpense(['receipt_number' => 'NF-1']),
        ]])
        ->assertSessionHasNoErrors();

    expect($draft->expenses()->count())->toBe(2);
});

test('a draft can be saved with several expenses', function () {
    $draft = ReimbursementRequest::factory()->create();

    $this->actingAs($draft->user)
        ->put(route('reimbursements.expenses.update', $draft), ['expenses' => [
            formExpense(['category' => 'food', 'description' => 'Almoço', 'amount' => '45,90']),
            formExpense(['amount' => '1.200,00', 'category' => 'lodging']),
            formExpense(['amount' => '0,10', 'notes' => 'Estacionamento rápido']),
        ]])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('reimbursements.edit', ['reimbursementRequest' => $draft, 'etapa' => 3]));

    $draft->refresh();

    expect($draft->expenses()->count())->toBe(3)
        ->and($draft->total_requested_cents)->toBe(124_600)
        ->and($draft->expenses()->where('notes', 'Estacionamento rápido')->exists())->toBeTrue();
});

test('expenses can be edited, removed and added to a saved draft', function () {
    $draft = ReimbursementRequest::factory()->create();
    [$kept, $removed] = Expense::factory()->for($draft)->count(2)->create(['amount_cents' => 10_000]);

    $this->actingAs($draft->user)
        ->put(route('reimbursements.expenses.update', $draft), ['expenses' => [
            formExpense(['id' => $kept->id, 'amount' => '250,00']),
            formExpense(['amount' => '30,00']),
        ]])
        ->assertSessionHasNoErrors();

    expect($kept->fresh()->amount_cents)->toBe(25_000)
        ->and($removed->fresh())->toBeNull()
        ->and($draft->expenses()->count())->toBe(2)
        ->and($draft->fresh()->total_requested_cents)->toBe(28_000);
});

test('an expense id from another request is never changed', function () {
    $draft = ReimbursementRequest::factory()->create();
    $foreign = Expense::factory()->create(['description' => 'Despesa de outra pessoa']);

    $this->actingAs($draft->user)
        ->put(route('reimbursements.expenses.update', $draft), ['expenses' => [
            formExpense(['id' => $foreign->id, 'description' => 'Tentativa de alteração']),
        ]])
        ->assertSessionHasNoErrors();

    expect($foreign->fresh()->description)->toBe('Despesa de outra pessoa')
        ->and($draft->expenses()->sole()->description)->toBe('Tentativa de alteração');
});

/*
|--------------------------------------------------------------------------
| Retomada e revisão
|--------------------------------------------------------------------------
*/

test('resuming a draft loads its data and expenses', function () {
    $draft = ReimbursementRequest::factory()->create([
        'requester_name' => 'Joana Fictícia',
        'cpf' => '52998224725',
        'department' => 'Comercial',
    ]);
    $expense = Expense::factory()->for($draft)->create([
        'category' => 'lodging',
        'amount_cents' => 123_456,
        'spent_on' => '2026-03-05',
        'receipt_number' => 'NF-77',
        'notes' => null,
    ]);

    $this->actingAs($draft->user)
        ->get(route('reimbursements.edit', ['reimbursementRequest' => $draft, 'etapa' => 2]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('reimbursements/form')
            ->where('step', 2)
            ->where('draft.id', $draft->id)
            ->where('requester.requester_name', 'Joana Fictícia')
            ->where('requester.cpf', '529.982.247-25')
            ->where('requester.department', 'Comercial')
            ->where('expenses.0', [
                'id' => $expense->id,
                'category' => 'lodging',
                'description' => $expense->description,
                'spent_on' => '2026-03-05',
                'amount' => '1.234,56',
                'receipt_number' => 'NF-77',
                'notes' => '',
            ])
        );
});

test('the step comes from the url and is limited to what the draft allows', function (mixed $step, int $expected, int $expenses) {
    $draft = ReimbursementRequest::factory()->withExpenses($expenses)->create();

    $this->actingAs($draft->user)
        ->get(route('reimbursements.edit', ['reimbursementRequest' => $draft, 'etapa' => $step]))
        ->assertInertia(fn (Assert $page) => $page->where('step', $expected));
})->with([
    'sem etapa abre a 1' => [null, 1, 1],
    'etapa 2' => [2, 2, 1],
    'revisão com despesas' => [3, 3, 1],
    'revisão sem despesas volta para a 2' => [3, 2, 0],
    'etapa acima de 3' => [9, 3, 1],
    'etapa inválida' => ['abc', 1, 1],
]);

test('the review step receives the saved data and the total', function () {
    $draft = ReimbursementRequest::factory()->create(['requester_name' => 'Joana Fictícia', 'cpf' => '52998224725']);
    Expense::factory()->for($draft)->create(['amount_cents' => 70_000, 'description' => 'Diária de hotel']);
    Expense::factory()->for($draft)->create(['amount_cents' => 65_000, 'description' => 'Passagem']);
    $draft->forceFill(['total_requested_cents' => 135_000])->save();

    $this->actingAs($draft->user)
        ->get(route('reimbursements.edit', ['reimbursementRequest' => $draft, 'etapa' => 3]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('step', 3)
            ->where('draft.totalRequested', '1.350,00')
            ->where('requester.cpf', '529.982.247-25')
            ->has('expenses', 2)
            ->where('expenses.0.description', 'Diária de hotel')
            ->where('expenses.0.amount', '700,00')
        );
});

/*
|--------------------------------------------------------------------------
| Dashboard
|--------------------------------------------------------------------------
*/

test('dashboard lists only the user drafts with a link to resume', function () {
    $user = User::factory()->create();
    $draft = ReimbursementRequest::factory()->for($user)->create(['justification' => 'Rascunho para retomar']);
    ReimbursementRequest::factory()->for($user)->pending()->create(['justification' => 'Já enviada']);
    ReimbursementRequest::factory()->create(['justification' => 'Rascunho de outra pessoa']);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->has('drafts', 1)
            ->where('drafts.0.justification', 'Rascunho para retomar')
            ->where('drafts.0.editUrl', route('reimbursements.edit', $draft))
        );
});
