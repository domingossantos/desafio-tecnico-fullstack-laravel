<?php

use App\Models\ReimbursementRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});

test('dashboard exibe visão vazia para usuário sem solicitações', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->where('overview.counts', [
                'total' => 0,
                'draft' => 0,
                'pending' => 0,
                'processing' => 0,
                'in_progress' => 0,
                'processed' => 0,
                'failed' => 0,
            ])
            ->where('overview.totals', [
                'requested_cents' => 0,
                'approved_cents' => 0,
                'rejected_cents' => 0,
            ])
            ->has('overview.recentRequests', 0)
            ->missing('overview.id')
            ->missing('overview.cpf')
        );
});

test('dashboard resume apenas as solicitações do usuário autenticado com props seguras', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();

    $draft = ReimbursementRequest::factory()->forUser($owner)->draft()->create([
        'created_at' => now()->subDays(5),
        'total_requested_cents' => 0,
    ]);
    $pending = ReimbursementRequest::factory()->forUser($owner)->pending()->create([
        'protocol' => 'REQ-2026-PEND01',
        'created_at' => now()->subDays(4),
        'total_requested_cents' => 10000,
    ]);
    $processing = ReimbursementRequest::factory()->forUser($owner)->processing()->create([
        'protocol' => 'REQ-2026-PROC01',
        'created_at' => now()->subDays(3),
        'total_requested_cents' => 20000,
    ]);
    $processed = ReimbursementRequest::factory()->forUser($owner)->processed()->create([
        'protocol' => 'REQ-2026-DONE01',
        'created_at' => now()->subDays(2),
        'total_requested_cents' => 135000,
        'total_approved_cents' => 65000,
        'total_rejected_cents' => 70000,
        'approved_count' => 3,
        'rejected_count' => 1,
    ]);
    $failed = ReimbursementRequest::factory()->forUser($owner)->failed()->create([
        'protocol' => 'REQ-2026-FAIL01',
        'created_at' => now()->subDay(),
        'total_requested_cents' => 5000,
    ]);
    $latest = ReimbursementRequest::factory()->forUser($owner)->processed()->create([
        'protocol' => 'REQ-2026-DONE02',
        'created_at' => now(),
        'total_requested_cents' => 30000,
        'total_approved_cents' => 30000,
        'total_rejected_cents' => 0,
        'approved_count' => 1,
        'rejected_count' => 0,
    ]);
    $latest->expenses()->create([
        'category' => 'food',
        'description' => 'Almoço',
        'spent_on' => '2026-12-01',
        'amount' => '300,00',
        'receipt_number' => 'REC-DASH',
        'notes' => null,
    ]);

    ReimbursementRequest::factory()->forUser($other)->processed()->create([
        'protocol' => 'REQ-2026-OTHER',
        'created_at' => now()->addMinute(),
        'total_requested_cents' => 999999,
        'total_approved_cents' => 999999,
    ]);
    ReimbursementRequest::factory()->forUser($other)->draft()->create([
        'created_at' => now()->addMinutes(2),
    ]);

    $this->actingAs($owner)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->where('overview.counts.total', 6)
            ->where('overview.counts.draft', 1)
            ->where('overview.counts.pending', 1)
            ->where('overview.counts.processing', 1)
            ->where('overview.counts.in_progress', 2)
            ->where('overview.counts.processed', 2)
            ->where('overview.counts.failed', 1)
            ->where('overview.totals.requested_cents', 200000)
            ->where('overview.totals.approved_cents', 95000)
            ->where('overview.totals.rejected_cents', 70000)
            ->has('overview.recentRequests', 5)
            ->where('overview.recentRequests.0.uuid', $latest->uuid)
            ->where('overview.recentRequests.0.protocol', 'REQ-2026-DONE02')
            ->where('overview.recentRequests.0.status', 'processed')
            ->where('overview.recentRequests.0.status_label', 'Processada')
            ->where('overview.recentRequests.0.total_requested_cents', 30000)
            ->where('overview.recentRequests.0.expenses_count', 1)
            ->where('overview.recentRequests.0.processed_at', $latest->processed_at?->toIso8601String())
            ->where('overview.recentRequests.1.uuid', $failed->uuid)
            ->where('overview.recentRequests.1.status', 'failed')
            ->where('overview.recentRequests.2.uuid', $processed->uuid)
            ->where('overview.recentRequests.3.uuid', $processing->uuid)
            ->where('overview.recentRequests.3.status', 'processing')
            ->where('overview.recentRequests.4.uuid', $pending->uuid)
            ->where('overview.recentRequests.4.status', 'pending')
            ->missing('overview.recentRequests.0.id')
            ->missing('overview.recentRequests.0.cpf')
            ->missing('overview.recentRequests.0.user_id')
            ->missing('overview.recentRequests.0.requester_name')
            ->missing('overview.recentRequests.0.email')
            ->where('overview.recentRequests', fn ($recent) => collect($recent)->pluck('uuid')->doesntContain($draft->uuid))
        );
});

test('dashboard não executa N+1 ao listar as últimas solicitações', function () {
    $single = User::factory()->create();
    $many = User::factory()->create();

    ReimbursementRequest::factory()->forUser($single)->processed()->create();

    foreach (range(1, 5) as $index) {
        $request = ReimbursementRequest::factory()->forUser($many)->processed()->create([
            'created_at' => now()->subMinutes($index),
        ]);
        $request->expenses()->create([
            'category' => 'food',
            'description' => 'Despesa '.$index,
            'spent_on' => '2026-12-01',
            'amount' => '10,00',
            'receipt_number' => 'REC-N1-'.$index,
            'notes' => null,
        ]);
    }

    DB::enableQueryLog();

    DB::flushQueryLog();
    $this->actingAs($single)->get(route('dashboard'))->assertOk();
    $singleQueries = count(DB::getQueryLog());

    DB::flushQueryLog();
    $this->actingAs($many)->get(route('dashboard'))->assertOk();
    $manyQueries = count(DB::getQueryLog());

    DB::disableQueryLog();

    expect($manyQueries)->toBe($singleQueries)
        ->and($singleQueries)->toBeLessThanOrEqual(4);
});
