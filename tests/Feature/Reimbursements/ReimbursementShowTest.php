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
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('guests are redirected to login', function () {
    $request = ReimbursementRequest::factory()->create();

    $this->get(route('reimbursements.show', $request))->assertRedirect(route('login'));
});

test('another user cannot see the details', function () {
    $request = ReimbursementRequest::factory()->processed()->create();

    $this->actingAs(User::factory()->create())
        ->get(route('reimbursements.show', $request))
        ->assertForbidden()
        ->assertInertia(fn (Assert $page) => $page->component('error')->where('status', 403));
});

test('a missing request shows the not found page', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('reimbursements.show', 999))
        ->assertNotFound()
        ->assertInertia(fn (Assert $page) => $page->component('error')->where('status', 404));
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
        ->assertInertia(fn (Assert $page) => $page
            ->component('reimbursements/show')
            ->where('request.protocol', 'REE-2026-000042')
            ->where('request.status', 'processed')
            ->where('request.statusLabel', 'Processada')
            ->where('request.totalRequested', '1.350,00')
            ->where('request.totalApproved', '650,00')
            ->where('request.totalRejected', '700,00')
            ->where('request.approvedCount', 3)
            ->where('request.rejectedCount', 1)
            ->has('expenses', 2)
            ->where('expenses.0.description', 'Almoço')
            ->where('expenses.0.amount', '200,00')
            ->where('expenses.0.resultLabel', 'Aprovada')
            ->where('expenses.0.rejectionReasons', [])
            ->where('expenses.1.description', 'Hotel caro')
            ->where('expenses.1.resultLabel', 'Reprovada')
            ->where('expenses.1.rejectionReasons', ['Valor acima de R$ 500,00', 'Comprovante repetido na solicitação']));
});

test('a request that is not processed yet has no approved or rejected totals', function () {
    $request = ReimbursementRequest::factory()->pending()->withExpenses(2)->create();

    $this->actingAs($request->user)
        ->get(route('reimbursements.show', $request))
        ->assertInertia(fn (Assert $page) => $page
            ->where('request.statusLabel', 'Aguardando processamento')
            ->where('request.expensesCount', 2)
            ->where('request.totalApproved', null)
            ->where('request.totalRejected', null)
            ->where('expenses.0.result', null)
            ->where('expenses.1.result', null));
});

test('the requester data is shown with a formatted cpf', function () {
    $request = ReimbursementRequest::factory()->processed()->create([
        'requester_name' => 'Maria Souza',
        'cpf' => '52998224725',
    ]);

    $this->actingAs($request->user)
        ->get(route('reimbursements.show', $request))
        ->assertInertia(fn (Assert $page) => $page
            ->where('request.requesterName', 'Maria Souza')
            ->where('request.cpf', '529.982.247-25'));
});

test('the processing attempts are listed with their errors', function () {
    $request = ReimbursementRequest::factory()->failed()->withExpenses(1)->create();
    ProcessingAttempt::factory()->for($request)->failed('Banco de dados indisponível.')->create(['attempt' => 1]);

    $this->actingAs($request->user)
        ->get(route('reimbursements.show', $request))
        ->assertInertia(fn (Assert $page) => $page
            ->has('attempts', 1)
            ->where('attempts.0.attempt', 1)
            ->where('attempts.0.status', 'failed')
            ->where('attempts.0.error', 'Banco de dados indisponível.'));
});

test('only a draft offers to continue editing', function (RequestStatus $status, bool $canEdit) {
    $request = ReimbursementRequest::factory()->create(['status' => $status]);

    $this->actingAs($request->user)
        ->get(route('reimbursements.show', $request))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('can.update', $canEdit));
})->with(array_map(fn (RequestStatus $status) => [$status, $status === RequestStatus::Draft], RequestStatus::cases()));

/*
|--------------------------------------------------------------------------
| Reprocessar
|--------------------------------------------------------------------------
*/

test('the retry button only appears for failed requests', function (RequestStatus $status, bool $canRetry) {
    $request = ReimbursementRequest::factory()->create(['status' => $status]);

    $this->actingAs($request->user)
        ->get(route('reimbursements.show', $request))
        ->assertInertia(fn (Assert $page) => $page->where('can.retry', $canRetry));
})->with(array_map(fn (RequestStatus $status) => [$status, $status === RequestStatus::Failed], RequestStatus::cases()));

test('retrying puts the request back on the queue', function () {
    Queue::fake();
    $request = ReimbursementRequest::factory()->failed()->withExpenses(1)->create();

    $this->actingAs($request->user)
        ->post(route('reimbursements.retry', $request))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('reimbursements.show', $request));

    expect($request->fresh()->status)->toBe(RequestStatus::Pending)
        ->and(session('status'))->toBe('Solicitação enviada para reprocessamento.');

    Queue::assertPushed(ProcessReimbursementRequest::class, 1);
});

test('a retry repeated from another tab is refused', function () {
    Queue::fake();
    $request = ReimbursementRequest::factory()->failed()->withExpenses(1)->create();

    $this->actingAs($request->user)->post(route('reimbursements.retry', $request));
    $this->actingAs($request->user)->post(route('reimbursements.retry', $request))->assertForbidden();

    Queue::assertPushed(ProcessReimbursementRequest::class, 1);
});

test('a request that is not failed cannot be retried', function () {
    Queue::fake();
    $request = ReimbursementRequest::factory()->processed()->create();

    $this->actingAs($request->user)
        ->post(route('reimbursements.retry', $request))
        ->assertForbidden();

    Queue::assertNothingPushed();
});

test('another user cannot retry a request', function () {
    Queue::fake();
    $request = ReimbursementRequest::factory()->failed()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('reimbursements.retry', $request))
        ->assertForbidden();

    expect($request->fresh()->status)->toBe(RequestStatus::Failed);
    Queue::assertNothingPushed();
});

/*
|--------------------------------------------------------------------------
| Atualização automática
|--------------------------------------------------------------------------
*/

test('the details page polls only while the request is queued', function (RequestStatus $status, bool $polls) {
    $request = ReimbursementRequest::factory()->create(['status' => $status]);

    $this->actingAs($request->user)
        ->get(route('reimbursements.show', $request))
        ->assertInertia(fn (Assert $page) => $page->where('shouldPoll', $polls));
})->with([
    'rascunho' => [RequestStatus::Draft, false],
    'aguardando' => [RequestStatus::Pending, true],
    'processando' => [RequestStatus::Processing, true],
    'processada' => [RequestStatus::Processed, false],
    'falha' => [RequestStatus::Failed, false],
]);

test('polling stops once the request is processed', function () {
    $request = ReimbursementRequest::factory()->processing()->create();

    $this->actingAs($request->user)
        ->get(route('reimbursements.show', $request))
        ->assertInertia(fn (Assert $page) => $page->where('shouldPoll', true));

    $request->forceFill(['status' => RequestStatus::Processed, 'processed_at' => now()])->save();

    $this->get(route('reimbursements.show', $request))
        ->assertInertia(fn (Assert $page) => $page
            ->where('shouldPoll', false)
            ->where('request.statusLabel', 'Processada'));
});
