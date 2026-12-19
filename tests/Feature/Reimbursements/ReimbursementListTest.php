<?php

use App\Enums\RequestStatus;
use App\Models\ReimbursementRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

/**
 * Cria uma solicitação identificável pelo departamento.
 */
function listedRequest(User $user, string $department, array $attributes = []): ReimbursementRequest
{
    return ReimbursementRequest::factory()->for($user)->create(['department' => $department, ...$attributes]);
}

/**
 * Abre a listagem como o usuário, com os filtros dados na query string.
 */
function visitList(User $user, array $query = []): TestResponse
{
    return test()->actingAs($user)->get(route('reimbursements.index', $query))->assertOk();
}

/**
 * Departamentos listados na página, na ordem em que aparecem.
 *
 * @return list<string>
 */
function listedDepartments(TestResponse $response): array
{
    return array_column($response->inertiaProps('requests.data'), 'department');
}

/*
|--------------------------------------------------------------------------
| Acesso e isolamento
|--------------------------------------------------------------------------
*/

test('guests are redirected to login', function () {
    $this->get(route('reimbursements.index'))->assertRedirect(route('login'));
});

test('the list is rendered by the react page', function () {
    visitList(User::factory()->create())
        ->assertInertia(fn (Assert $page) => $page
            ->component('reimbursements/index')
            ->has('statuses', count(RequestStatus::cases()))
            ->where('statuses.0', ['value' => 'draft', 'label' => 'Rascunho'])
        );
});

test('users only see their own requests', function () {
    $user = User::factory()->create();
    listedRequest($user, 'Depto Meu 1');
    listedRequest($user, 'Depto Meu 2');
    $other = User::factory()->create();
    listedRequest($other, 'Depto Alheio 1');
    listedRequest($other, 'Depto Alheio 2');

    $response = visitList($user);

    expect(listedDepartments($response))->toEqualCanonicalizing(['Depto Meu 1', 'Depto Meu 2'])
        ->and($response->inertiaProps('requests.total'))->toBe(2);
});

test('filters and pagination never reach other users requests', function () {
    $user = User::factory()->create();
    listedRequest($user, 'Depto Meu', ['status' => RequestStatus::Failed]);
    ReimbursementRequest::factory()->count(12)->failed()->create(['department' => 'Depto Alheio']);

    $response = visitList($user, ['status' => 'failed']);

    expect(listedDepartments($response))->toBe(['Depto Meu'])
        ->and($response->inertiaProps('requests.total'))->toBe(1)
        ->and($response->inertiaProps('requests.last_page'))->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Filtros
|--------------------------------------------------------------------------
*/

test('filters by status from the query string', function (RequestStatus $status) {
    $user = User::factory()->create();

    foreach (RequestStatus::cases() as $case) {
        listedRequest($user, "Depto {$case->value}", ['status' => $case]);
    }

    $response = visitList($user, ['status' => $status->value]);

    expect(listedDepartments($response))->toBe(["Depto {$status->value}"])
        ->and($response->inertiaProps('filters.status'))->toBe($status->value);
})->with(RequestStatus::cases());

test('filters by period using the creation date, inclusive', function () {
    $user = User::factory()->create();
    listedRequest($user, 'Depto fevereiro', ['created_at' => '2026-02-28 23:59:59']);
    listedRequest($user, 'Depto inicio', ['created_at' => '2026-03-01 00:00:00']);
    listedRequest($user, 'Depto meio', ['created_at' => '2026-03-15 12:00:00']);
    listedRequest($user, 'Depto fim', ['created_at' => '2026-03-31 23:59:59']);
    listedRequest($user, 'Depto abril', ['created_at' => '2026-04-01 00:00:00']);

    $response = visitList($user, ['de' => '2026-03-01', 'ate' => '2026-03-31']);

    expect(listedDepartments($response))->toBe(['Depto fim', 'Depto meio', 'Depto inicio']);
});

test('the period can be open on either side', function (array $query, array $visible) {
    $user = User::factory()->create();
    listedRequest($user, 'Depto janeiro', ['created_at' => '2026-01-10 10:00:00']);
    listedRequest($user, 'Depto marco', ['created_at' => '2026-03-10 10:00:00']);

    expect(listedDepartments(visitList($user, $query)))->toBe($visible);
})->with([
    'só data inicial' => [['de' => '2026-02-01'], ['Depto marco']],
    'só data final' => [['ate' => '2026-02-01'], ['Depto janeiro']],
]);

test('status and period can be combined', function () {
    $user = User::factory()->create();
    listedRequest($user, 'Depto alvo', ['status' => RequestStatus::Processed, 'created_at' => '2026-03-10 10:00:00']);
    listedRequest($user, 'Depto outro status', ['status' => RequestStatus::Failed, 'created_at' => '2026-03-10 10:00:00']);
    listedRequest($user, 'Depto fora do periodo', ['status' => RequestStatus::Processed, 'created_at' => '2026-05-10 10:00:00']);

    $response = visitList($user, ['status' => 'processed', 'de' => '2026-03-01', 'ate' => '2026-03-31']);

    expect(listedDepartments($response))->toBe(['Depto alvo']);
});

test('the active filters are sent back to the screen', function () {
    $response = visitList(User::factory()->create(), ['status' => 'failed', 'de' => '2026-03-01', 'ate' => '2026-03-31']);

    expect($response->inertiaProps('filters'))->toBe(['status' => 'failed', 'de' => '2026-03-01', 'ate' => '2026-03-31']);
});

test('invalid filter values in the url are ignored', function (array $query) {
    $user = User::factory()->create();
    listedRequest($user, 'Depto A');
    listedRequest($user, 'Depto B', ['status' => RequestStatus::Processed]);

    $response = visitList($user, $query);

    expect(listedDepartments($response))->toEqualCanonicalizing(['Depto A', 'Depto B'])
        ->and($response->inertiaProps('filters'))->toBe(['status' => '', 'de' => '', 'ate' => '']);
})->with([
    'valores inválidos' => [['status' => 'inexistente', 'de' => '2026-02-31', 'ate' => 'ontem']],
    'listas no lugar de texto' => [['status' => ['failed'], 'de' => ['2026-01-01']]],
]);

test('an empty result keeps the filters so the screen can explain it', function () {
    $user = User::factory()->create();
    listedRequest($user, 'Depto A');

    $response = visitList($user, ['status' => 'failed']);

    expect($response->inertiaProps('requests.data'))->toBe([])
        ->and($response->inertiaProps('requests.total'))->toBe(0)
        ->and($response->inertiaProps('filters.status'))->toBe('failed');
});

/*
|--------------------------------------------------------------------------
| Colunas
|--------------------------------------------------------------------------
*/

test('each row has the columns of the list', function () {
    $user = User::factory()->create();
    $processed = listedRequest($user, 'Depto Processada', [
        'status' => RequestStatus::Processed,
        'protocol' => 'REE-2026-000010',
        'created_at' => '2026-03-02 09:00:00',
        'processed_at' => '2026-03-10 14:35:00',
        'total_requested_cents' => 135_000,
        'total_approved_cents' => 65_000,
    ]);

    visitList($user)->assertInertia(fn (Assert $page) => $page
        ->where('requests.data.0', [
            'id' => $processed->id,
            'protocol' => 'REE-2026-000010',
            'createdAt' => '02/03/2026',
            'department' => 'Depto Processada',
            'status' => 'processed',
            'statusLabel' => 'Processada',
            'processedAt' => '10/03/2026 14:35',
            'totalRequested' => '1.350,00',
            'totalApproved' => '650,00',
            'showUrl' => route('reimbursements.show', $processed),
        ])
    );
});

test('completion date and approved total appear only after processing', function () {
    $user = User::factory()->create();
    listedRequest($user, 'Depto Aguardando', ['status' => RequestStatus::Pending]);

    $row = visitList($user)->inertiaProps('requests.data.0');

    expect($row['statusLabel'])->toBe('Aguardando processamento')
        ->and($row['processedAt'])->toBeNull()
        ->and($row['totalApproved'])->toBeNull();
});

/*
|--------------------------------------------------------------------------
| Paginação
|--------------------------------------------------------------------------
*/

test('requests are paginated 10 per page, newest first', function () {
    $user = User::factory()->create();

    foreach (range(1, 15) as $day) {
        listedRequest($user, sprintf('Item %02d', $day), ['created_at' => sprintf('2026-03-%02d 10:00:00', $day)]);
    }

    $firstPage = visitList($user);
    expect(listedDepartments($firstPage))->toBe(array_map(fn ($day) => sprintf('Item %02d', $day), range(15, 6)))
        ->and($firstPage->inertiaProps('requests.total'))->toBe(15)
        ->and($firstPage->inertiaProps('requests.last_page'))->toBe(2);

    expect(listedDepartments(visitList($user, ['page' => 2])))
        ->toBe(['Item 05', 'Item 04', 'Item 03', 'Item 02', 'Item 01']);
});

test('pagination links keep the filters', function () {
    $user = User::factory()->create();
    ReimbursementRequest::factory()->for($user)->count(12)->failed()->create();

    $nextPage = visitList($user, ['status' => 'failed'])->inertiaProps('requests.next_page_url');

    expect($nextPage)->toContain('status=failed')->toContain('page=2');
});

test('the list does not run one query per request', function () {
    $user = User::factory()->create();
    listedRequest($user, 'Depto 1');

    $countQueries = function () use ($user) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($user)->get(route('reimbursements.index'))->assertOk();

        return count(DB::getQueryLog());
    };

    $withOne = $countQueries();
    ReimbursementRequest::factory()->for($user)->count(9)->processed()->create();
    $withTen = $countQueries();

    expect($withTen)->toBe($withOne);
});

/*
|--------------------------------------------------------------------------
| Atualização automática
|--------------------------------------------------------------------------
*/

test('the list polls only while a request on the page is queued', function (RequestStatus $status, bool $polls) {
    $user = User::factory()->create();
    listedRequest($user, 'Depto A', ['status' => RequestStatus::Processed]);
    listedRequest($user, 'Depto B', ['status' => $status]);

    expect(visitList($user)->inertiaProps('shouldPoll'))->toBe($polls);
})->with([
    'rascunho' => [RequestStatus::Draft, false],
    'aguardando' => [RequestStatus::Pending, true],
    'processando' => [RequestStatus::Processing, true],
    'processada' => [RequestStatus::Processed, false],
    'falha' => [RequestStatus::Failed, false],
]);
