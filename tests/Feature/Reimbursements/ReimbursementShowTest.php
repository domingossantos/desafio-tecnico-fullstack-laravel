<?php

use App\Enums\RejectionReason;
use App\Enums\RequestStatus;
use App\Jobs\ProcessReimbursementRequest;
use App\Models\Expense;
use App\Models\ProcessingAttempt;
use App\Models\ReimbursementRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

uses(RefreshDatabase::class);

const SHOW_PAGE = 'pages::reimbursements.show';

test('guests are redirected to login', function () {
    $request = ReimbursementRequest::factory()->create();

    $this->get(route('reimbursements.show', $request))->assertRedirect(route('login'));
});

test('another user cannot see the details', function () {
    $request = ReimbursementRequest::factory()->processed()->create();

    $this->actingAs(User::factory()->create())
        ->get(route('reimbursements.show', $request))
        ->assertForbidden();
});

test('a processed request shows the result, totals and rejection reasons', function () {
    $request = ReimbursementRequest::factory()->processed()->create([
        'protocol' => 'REE-2026-000042',
        'total_requested_cents' => 135_000,
        'total_approved_cents' => 65_000,
        'total_rejected_cents' => 70_000,
        'approved_count' => 3,
        'rejected_count' => 1,
    ]);
    Expense::factory()->for($request)->approved()->create(['description' => 'Almoço', 'amount_cents' => 20_000]);
    Expense::factory()->for($request)->rejected(RejectionReason::AmountAboveLimit, RejectionReason::DuplicateReceipt)
        ->create(['description' => 'Hotel caro', 'amount_cents' => 70_000]);

    $this->actingAs($request->user)
        ->get(route('reimbursements.show', $request))
        ->assertOk()
        ->assertSee('Solicitação REE-2026-000042')
        ->assertSee('Processada')
        ->assertSee('R$ 1.350,00')
        ->assertSee('R$ 650,00')
        ->assertSee('R$ 700,00')
        ->assertSee('3 despesas aprovadas')
        ->assertSee('1 despesa reprovada')
        ->assertSeeInOrder(['Almoço', 'Aprovada', 'Hotel caro', 'Reprovada', 'Valor acima de R$ 500,00', 'Comprovante repetido na solicitação']);
});

test('a request that is not processed yet shows no approved or rejected totals', function () {
    $request = ReimbursementRequest::factory()->pending()->withExpenses(2)->create();

    $this->actingAs($request->user)
        ->get(route('reimbursements.show', $request))
        ->assertOk()
        ->assertSee('Aguardando processamento')
        ->assertDontSee('despesas aprovadas')
        ->assertDontSee('Reprovada');
});

test('the processing attempts are listed with their errors', function () {
    $request = ReimbursementRequest::factory()->failed()->withExpenses(1)->create();
    ProcessingAttempt::factory()->for($request)->failed('Banco de dados indisponível.')->create(['attempt' => 1]);

    $this->actingAs($request->user)
        ->get(route('reimbursements.show', $request))
        ->assertSee('Tentativas de processamento')
        ->assertSee('Banco de dados indisponível.');
});

test('only a draft offers to continue editing', function (RequestStatus $status, bool $canEdit) {
    $request = ReimbursementRequest::factory()->create(['status' => $status]);

    $response = $this->actingAs($request->user)->get(route('reimbursements.show', $request))->assertOk();

    $canEdit
        ? $response->assertSee(route('reimbursements.edit', $request))
        : $response->assertDontSee(route('reimbursements.edit', $request));
})->with(array_map(fn (RequestStatus $status) => [$status, $status === RequestStatus::Draft], RequestStatus::cases()));

/*
|--------------------------------------------------------------------------
| Reprocessar
|--------------------------------------------------------------------------
*/

test('the retry button only appears for failed requests', function (RequestStatus $status, bool $hasButton) {
    $request = ReimbursementRequest::factory()->create(['status' => $status]);

    $response = $this->actingAs($request->user)->get(route('reimbursements.show', $request))->assertOk();

    $hasButton ? $response->assertSee('Reprocessar') : $response->assertDontSee('Reprocessar');
})->with(array_map(fn (RequestStatus $status) => [$status, $status === RequestStatus::Failed], RequestStatus::cases()));

test('retrying puts the request back on the queue', function () {
    Queue::fake();
    $request = ReimbursementRequest::factory()->failed()->withExpenses(1)->create();

    Livewire::actingAs($request->user)->test(SHOW_PAGE, ['reimbursementRequest' => $request])
        ->call('retry')
        ->assertHasNoErrors()
        ->assertRedirect(route('reimbursements.show', $request));

    expect($request->fresh()->status)->toBe(RequestStatus::Pending)
        ->and(session('status'))->toBe('Solicitação enviada para reprocessamento.');

    Queue::assertPushed(ProcessReimbursementRequest::class, 1);
});

test('a request that is not failed cannot be retried', function () {
    Queue::fake();
    $request = ReimbursementRequest::factory()->processed()->create();

    Livewire::actingAs($request->user)->test(SHOW_PAGE, ['reimbursementRequest' => $request])
        ->call('retry')
        ->assertForbidden();

    Queue::assertNothingPushed();
});

/*
|--------------------------------------------------------------------------
| Atualização automática
|--------------------------------------------------------------------------
*/

test('the details page polls only while the request is queued', function (RequestStatus $status, bool $polls) {
    $request = ReimbursementRequest::factory()->create(['status' => $status]);

    $response = $this->actingAs($request->user)->get(route('reimbursements.show', $request))->assertOk();

    $polls ? $response->assertSee('wire:poll', false) : $response->assertDontSee('wire:poll', false);
})->with([
    'rascunho' => [RequestStatus::Draft, false],
    'aguardando' => [RequestStatus::Pending, true],
    'processando' => [RequestStatus::Processing, true],
    'processada' => [RequestStatus::Processed, false],
    'falha' => [RequestStatus::Failed, false],
]);

test('polling stops once the request is processed', function () {
    $request = ReimbursementRequest::factory()->processing()->create();

    $component = Livewire::actingAs($request->user)->test(SHOW_PAGE, ['reimbursementRequest' => $request])
        ->assertSeeHtml('wire:poll');

    $request->forceFill(['status' => RequestStatus::Processed, 'processed_at' => now()])->save();

    $component->call('$refresh')
        ->assertDontSeeHtml('wire:poll')
        ->assertSee('Processada');
});
