<?php

use App\Actions\SubmitRequest;
use App\Enums\RequestStatus;
use App\Jobs\ProcessReimbursementRequest;
use App\Models\ReimbursementRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(fn () => Queue::fake());

test('submitting a draft puts it on the queue', function () {
    $draft = ReimbursementRequest::factory()->withExpenses(2)->create();

    $submitted = app(SubmitRequest::class)->handle($draft);

    expect($submitted)->toBeTrue()
        ->and($draft->status)->toBe(RequestStatus::Pending)
        ->and($draft->protocol)->toBe(sprintf('REE-%d-%06d', now()->year, $draft->id))
        ->and($draft->submitted_at)->not->toBeNull();

    Queue::assertPushed(ProcessReimbursementRequest::class, 1);
    Queue::assertPushed(ProcessReimbursementRequest::class, fn ($job) => $job->requestId === $draft->id);
});

test('a duplicated submit is ignored', function () {
    $draft = ReimbursementRequest::factory()->withExpenses(1)->create();
    // Duas cópias do mesmo rascunho, como duas abas abertas ou um duplo clique.
    $firstTab = ReimbursementRequest::find($draft->id);
    $secondTab = ReimbursementRequest::find($draft->id);

    $first = app(SubmitRequest::class)->handle($firstTab);
    $protocol = $firstTab->protocol;
    $second = app(SubmitRequest::class)->handle($secondTab);

    expect($first)->toBeTrue()
        ->and($second)->toBeFalse()
        ->and($draft->fresh()->protocol)->toBe($protocol);

    Queue::assertPushed(ProcessReimbursementRequest::class, 1);
});

test('only drafts can be submitted', function (string $state) {
    $request = ReimbursementRequest::factory()->withExpenses(1)->{$state}()->create();
    $before = $request->fresh();

    expect(app(SubmitRequest::class)->handle($request))->toBeFalse()
        ->and($request->status)->toBe($before->status)
        ->and($request->protocol)->toBe($before->protocol);

    Queue::assertNothingPushed();
})->with(['pending', 'processing', 'processed', 'failed']);

test('a draft without expenses cannot be submitted', function () {
    $draft = ReimbursementRequest::factory()->create();

    expect(app(SubmitRequest::class)->handle($draft))->toBeFalse()
        ->and($draft->status)->toBe(RequestStatus::Draft);

    Queue::assertNothingPushed();
});

test('the job is dispatched only after the transaction commits', function () {
    $draft = ReimbursementRequest::factory()->withExpenses(1)->create();

    app(SubmitRequest::class)->handle($draft);

    // O Queue::fake registra na hora; quem respeita o afterCommit é a fila real
    // (Redis/database), que só publica o job depois do COMMIT.
    Queue::assertPushed(ProcessReimbursementRequest::class, fn ($job) => $job->afterCommit === true);
});

test('a rolled back submit leaves the request as a draft', function () {
    $draft = ReimbursementRequest::factory()->withExpenses(1)->create();

    try {
        DB::transaction(function () use ($draft) {
            app(SubmitRequest::class)->handle($draft);

            throw new RuntimeException('Algo deu errado depois do envio.');
        });
    } catch (RuntimeException) {
        // A transação foi desfeita.
    }

    expect($draft->fresh()->status)->toBe(RequestStatus::Draft)
        ->and($draft->fresh()->protocol)->toBeNull();
});

test('the review step submits the request and opens its details', function () {
    $draft = ReimbursementRequest::factory()->withExpenses(2)->create();

    $this->actingAs($draft->user)
        ->post(route('reimbursements.submit', $draft))
        ->assertRedirect(route('reimbursements.show', $draft));

    $draft->refresh();

    expect($draft->status)->toBe(RequestStatus::Pending)
        ->and(session('status'))->toBe("Solicitação enviada. Protocolo {$draft->protocol}.");

    Queue::assertPushed(ProcessReimbursementRequest::class, 1);
});

test('after submitting, the details page shows the protocol', function () {
    $draft = ReimbursementRequest::factory()->withExpenses(1)->create();

    $this->actingAs($draft->user)
        ->followingRedirects()
        ->post(route('reimbursements.submit', $draft))
        ->assertInertia(fn (Assert $page) => $page
            ->component('reimbursements/show')
            ->where('request.status', 'pending')
            ->where('flash.status', "Solicitação enviada. Protocolo {$draft->fresh()->protocol}."));
});

test('a request submitted in another tab cannot be submitted again from the form', function () {
    $draft = ReimbursementRequest::factory()->withExpenses(1)->create();

    app(SubmitRequest::class)->handle($draft);

    $this->actingAs($draft->user)
        ->post(route('reimbursements.submit', $draft))
        ->assertForbidden();

    Queue::assertPushed(ProcessReimbursementRequest::class, 1);
});

test('another user cannot submit a draft', function () {
    $draft = ReimbursementRequest::factory()->withExpenses(1)->create();

    $this->actingAs(User::factory()->create())
        ->post(route('reimbursements.submit', $draft))
        ->assertForbidden();

    expect($draft->fresh()->status)->toBe(RequestStatus::Draft);
    Queue::assertNothingPushed();
});

test('dashboard shows the protocol after submitting', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->withSession(['status' => 'Solicitação enviada. Protocolo REE-2026-000042.'])
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('flash.status', 'Solicitação enviada. Protocolo REE-2026-000042.'));
});
