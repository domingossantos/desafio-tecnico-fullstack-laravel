<?php

use App\Models\Expense;
use App\Models\ReimbursementRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;

uses(RefreshDatabase::class);

const FORM = 'pages::reimbursements.form';

function formExpense(array $overrides = []): array
{
    return [
        'key' => 'new-'.fake()->unique()->lexify('????????'),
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
});

test('create page starts on step 1 with the user data', function () {
    $user = User::factory()->create(['name' => 'Joana Fictícia', 'email' => 'joana@example.com']);

    $this->actingAs($user)->get(route('reimbursements.create'))->assertOk()->assertSee('Nova solicitação de reembolso');

    Livewire::actingAs($user)->test(FORM)
        ->assertSet('step', 1)
        ->assertSet('requester_name', 'Joana Fictícia')
        ->assertSet('email', 'joana@example.com');
});

test('another user cannot open a draft', function () {
    $draft = ReimbursementRequest::factory()->create();

    $this->actingAs(User::factory()->create())
        ->get(route('reimbursements.edit', $draft))
        ->assertForbidden();
});

test('a request that is no longer a draft cannot be edited', function () {
    $request = ReimbursementRequest::factory()->pending()->create();

    $this->actingAs($request->user)
        ->get(route('reimbursements.edit', $request))
        ->assertForbidden();
});

/*
|--------------------------------------------------------------------------
| Etapa 1: solicitante
|--------------------------------------------------------------------------
*/

test('step 1 validates the requester data on the server', function (string $field, string $value, string $message) {
    $user = User::factory()->create();

    Livewire::actingAs($user)->test(FORM)
        ->set('requester_name', 'Joana Fictícia')
        ->set('cpf', '529.982.247-25')
        ->set('email', 'joana@example.com')
        ->set('department', 'Comercial')
        ->set('justification', 'Visita a cliente.')
        ->set($field, $value)
        ->call('next')
        ->assertHasErrors([$field => $message])
        ->assertSet('step', 1);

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

    $component = Livewire::actingAs($user)->test(FORM)
        ->set('requester_name', 'Joana Fictícia')
        ->set('cpf', '529.982.247-25')
        ->set('email', 'joana@example.com')
        ->set('department', 'Comercial')
        ->set('justification', 'Visita a cliente.')
        ->call('next')
        ->assertHasNoErrors();

    $draft = ReimbursementRequest::sole();

    $component->assertRedirect(route('reimbursements.edit', ['reimbursementRequest' => $draft, 'etapa' => 2]));

    expect($draft->user_id)->toBe($user->id)
        ->and($draft->cpf)->toBe('52998224725')
        ->and($draft->department)->toBe('Comercial');
});

test('changing step 1 of an existing draft updates it', function () {
    $draft = ReimbursementRequest::factory()->create(['department' => 'Comercial']);

    Livewire::actingAs($draft->user)->test(FORM, ['reimbursementRequest' => $draft])
        ->set('department', 'Marketing')
        ->call('next')
        ->assertHasNoErrors()
        ->assertSet('step', 2)
        ->assertCount('expenses', 1)
        ->assertNoRedirect();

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

    Livewire::actingAs($draft->user)->withQueryParams(['etapa' => 2])->test(FORM, ['reimbursementRequest' => $draft])
        ->set('expenses', [])
        ->call('next')
        ->assertHasErrors(['expenses' => 'Adicione pelo menos uma despesa.'])
        ->assertSet('step', 2);
});

test('step 2 validates each expense on the server', function (string $field, string $value, string $message) {
    $draft = ReimbursementRequest::factory()->create();

    Livewire::actingAs($draft->user)->withQueryParams(['etapa' => 2])->test(FORM, ['reimbursementRequest' => $draft])
        ->set('expenses', [formExpense(), formExpense([$field => $value])])
        ->call('next')
        ->assertHasErrors(["expenses.1.{$field}" => $message])
        ->assertSet('step', 2);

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

test('a draft can be saved with several expenses', function () {
    $draft = ReimbursementRequest::factory()->create();

    $component = Livewire::actingAs($draft->user)->withQueryParams(['etapa' => 2])->test(FORM, ['reimbursementRequest' => $draft])
        ->assertCount('expenses', 1);

    $component
        ->set('expenses.0.category', 'food')
        ->set('expenses.0.description', 'Almoço')
        ->set('expenses.0.spent_on', '2026-03-02')
        ->set('expenses.0.amount', '45,90')
        ->set('expenses.0.receipt_number', 'NF-1')
        ->call('addExpense')
        ->set('expenses.1', formExpense(['amount' => '1.200,00', 'category' => 'lodging']))
        ->call('addExpense')
        ->set('expenses.2', formExpense(['amount' => '0,10', 'notes' => 'Estacionamento rápido']))
        ->call('next')
        ->assertHasNoErrors()
        ->assertSet('step', 3)
        ->assertSee('R$ 1.246,00');

    $draft->refresh();

    expect($draft->expenses()->count())->toBe(3)
        ->and($draft->total_requested_cents)->toBe(124_600)
        ->and(collect($component->get('expenses'))->pluck('id')->filter()->count())->toBe(3);
});

test('expenses can be edited, removed and added to a saved draft', function () {
    $draft = ReimbursementRequest::factory()->create();
    [$kept, $removed] = Expense::factory()->for($draft)->count(2)->create(['amount_cents' => 10_000]);

    $component = Livewire::actingAs($draft->user)->withQueryParams(['etapa' => 2])->test(FORM, ['reimbursementRequest' => $draft]);

    $keys = collect($component->get('expenses'))->pluck('key', 'id');

    $component
        ->set('expenses.0.amount', '250,00')
        ->call('removeExpense', $keys[$removed->id])
        ->call('addExpense')
        ->set('expenses.1', formExpense(['amount' => '30,00']))
        ->call('next')
        ->assertHasNoErrors()
        ->assertSet('step', 3);

    expect($kept->fresh()->amount_cents)->toBe(25_000)
        ->and($removed->fresh())->toBeNull()
        ->and($draft->expenses()->count())->toBe(2)
        ->and($draft->fresh()->total_requested_cents)->toBe(28_000);
});

test('removing an expense only takes effect when advancing', function () {
    $draft = ReimbursementRequest::factory()->create();
    $expense = Expense::factory()->for($draft)->create();

    Livewire::actingAs($draft->user)->withQueryParams(['etapa' => 2])->test(FORM, ['reimbursementRequest' => $draft])
        ->call('removeExpense', 'expense-'.$expense->id)
        ->assertCount('expenses', 0);

    expect($expense->fresh())->not->toBeNull();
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
        'amount_cents' => 123_456,
        'spent_on' => '2026-03-05',
        'receipt_number' => 'NF-77',
    ]);

    Livewire::actingAs($draft->user)->withQueryParams(['etapa' => 2])->test(FORM, ['reimbursementRequest' => $draft])
        ->assertSet('step', 2)
        ->assertSet('requester_name', 'Joana Fictícia')
        ->assertSet('cpf', '529.982.247-25')
        ->assertSet('department', 'Comercial')
        ->assertSet('expenses.0.id', $expense->id)
        ->assertSet('expenses.0.amount', '1.234,56')
        ->assertSet('expenses.0.spent_on', '2026-03-05')
        ->assertSet('expenses.0.receipt_number', 'NF-77');
});

test('resuming without a step opens step 1', function () {
    $draft = ReimbursementRequest::factory()->withExpenses(1)->create();

    Livewire::actingAs($draft->user)->test(FORM, ['reimbursementRequest' => $draft])
        ->assertSet('step', 1);
});

test('the review step needs saved expenses', function () {
    $draft = ReimbursementRequest::factory()->create();

    Livewire::actingAs($draft->user)->withQueryParams(['etapa' => 3])->test(FORM, ['reimbursementRequest' => $draft])
        ->assertSet('step', 2)
        ->assertCount('expenses', 1);
});

test('the review step shows the saved data and the submit button', function () {
    $draft = ReimbursementRequest::factory()->create(['requester_name' => 'Joana Fictícia', 'cpf' => '52998224725']);
    Expense::factory()->for($draft)->create(['amount_cents' => 70_000, 'description' => 'Diária de hotel']);
    Expense::factory()->for($draft)->create(['amount_cents' => 65_000, 'description' => 'Passagem']);
    $draft->forceFill(['total_requested_cents' => 135_000])->save();

    $this->actingAs($draft->user)
        ->get(route('reimbursements.edit', ['reimbursementRequest' => $draft, 'etapa' => 3]))
        ->assertOk()
        ->assertSee('Rascunho salvo')
        ->assertSee('Joana Fictícia')
        ->assertSee('529.982.247-25')
        ->assertSee('Diária de hotel')
        ->assertSee('R$ 700,00')
        ->assertSee('R$ 1.350,00')
        ->assertSee('Enviar solicitação');
});

test('going back keeps what was typed', function () {
    $draft = ReimbursementRequest::factory()->create();

    Livewire::actingAs($draft->user)->withQueryParams(['etapa' => 2])->test(FORM, ['reimbursementRequest' => $draft])
        ->set('expenses.0.description', 'Almoço')
        ->call('back')
        ->assertSet('step', 1)
        ->assertSet('expenses.0.description', 'Almoço');
});

test('the expenses step has the live total wired to alpine', function () {
    $draft = ReimbursementRequest::factory()->create();

    $this->actingAs($draft->user)
        ->get(route('reimbursements.edit', ['reimbursementRequest' => $draft, 'etapa' => 2]))
        ->assertOk()
        ->assertSee('x-text="total"', false)
        ->assertSee('this.$wire.expenses', false);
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
