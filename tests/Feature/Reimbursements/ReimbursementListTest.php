<?php

use App\Enums\RequestStatus;
use App\Models\ReimbursementRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(RefreshDatabase::class);

const LIST_PAGE = 'pages::reimbursements.index';

/**
 * Cria uma solicitação identificável pelo departamento (que aparece na tabela).
 */
function listedRequest(User $user, string $department, array $attributes = []): ReimbursementRequest
{
    return ReimbursementRequest::factory()->for($user)->create(['department' => $department, ...$attributes]);
}

/*
|--------------------------------------------------------------------------
| Acesso e isolamento
|--------------------------------------------------------------------------
*/

test('guests are redirected to login', function () {
    $this->get(route('reimbursements.index'))->assertRedirect(route('login'));
});

test('users only see their own requests', function () {
    $user = User::factory()->create();
    listedRequest($user, 'Depto Meu 1');
    listedRequest($user, 'Depto Meu 2');
    $other = User::factory()->create();
    listedRequest($other, 'Depto Alheio 1');
    listedRequest($other, 'Depto Alheio 2');

    $component = Livewire::actingAs($user)->test(LIST_PAGE)
        ->assertSee('Depto Meu 1')
        ->assertSee('Depto Meu 2')
        ->assertDontSee('Depto Alheio');

    expect($component->instance()->requests->total())->toBe(2);
});

test('filters and pagination never reach other users requests', function () {
    $user = User::factory()->create();
    listedRequest($user, 'Depto Meu', ['status' => RequestStatus::Failed]);
    ReimbursementRequest::factory()->count(12)->failed()->create(['department' => 'Depto Alheio']);

    $component = Livewire::actingAs($user)->withQueryParams(['status' => 'failed'])->test(LIST_PAGE)
        ->assertSee('Depto Meu')
        ->assertDontSee('Depto Alheio');

    expect($component->instance()->requests->total())->toBe(1)
        ->and($component->instance()->requests->lastPage())->toBe(1);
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

    $component = Livewire::actingAs($user)->withQueryParams(['status' => $status->value])->test(LIST_PAGE)
        ->assertSet('status', $status->value)
        ->assertSee("Depto {$status->value}");

    foreach (RequestStatus::cases() as $case) {
        if ($case !== $status) {
            $component->assertDontSee("Depto {$case->value}");
        }
    }
})->with(RequestStatus::cases());

test('filters by period using the creation date, inclusive', function () {
    $user = User::factory()->create();
    listedRequest($user, 'Depto fevereiro', ['created_at' => '2026-02-28 23:59:59']);
    listedRequest($user, 'Depto inicio', ['created_at' => '2026-03-01 00:00:00']);
    listedRequest($user, 'Depto meio', ['created_at' => '2026-03-15 12:00:00']);
    listedRequest($user, 'Depto fim', ['created_at' => '2026-03-31 23:59:59']);
    listedRequest($user, 'Depto abril', ['created_at' => '2026-04-01 00:00:00']);

    Livewire::actingAs($user)->withQueryParams(['de' => '2026-03-01', 'ate' => '2026-03-31'])->test(LIST_PAGE)
        ->assertSee('Depto inicio')
        ->assertSee('Depto meio')
        ->assertSee('Depto fim')
        ->assertDontSee('Depto fevereiro')
        ->assertDontSee('Depto abril');
});

test('the period can be open on either side', function (array $query, array $visible, array $hidden) {
    $user = User::factory()->create();
    listedRequest($user, 'Depto janeiro', ['created_at' => '2026-01-10 10:00:00']);
    listedRequest($user, 'Depto marco', ['created_at' => '2026-03-10 10:00:00']);

    $component = Livewire::actingAs($user)->withQueryParams($query)->test(LIST_PAGE);

    foreach ($visible as $department) {
        $component->assertSee($department);
    }

    foreach ($hidden as $department) {
        $component->assertDontSee($department);
    }
})->with([
    'só data inicial' => [['de' => '2026-02-01'], ['Depto marco'], ['Depto janeiro']],
    'só data final' => [['ate' => '2026-02-01'], ['Depto janeiro'], ['Depto marco']],
]);

test('status and period can be combined', function () {
    $user = User::factory()->create();
    listedRequest($user, 'Depto alvo', ['status' => RequestStatus::Processed, 'created_at' => '2026-03-10 10:00:00']);
    listedRequest($user, 'Depto outro status', ['status' => RequestStatus::Failed, 'created_at' => '2026-03-10 10:00:00']);
    listedRequest($user, 'Depto fora do periodo', ['status' => RequestStatus::Processed, 'created_at' => '2026-05-10 10:00:00']);

    Livewire::actingAs($user)
        ->withQueryParams(['status' => 'processed', 'de' => '2026-03-01', 'ate' => '2026-03-31'])
        ->test(LIST_PAGE)
        ->assertSee('Depto alvo')
        ->assertDontSee('Depto outro status')
        ->assertDontSee('Depto fora do periodo');
});

test('invalid filter values in the url are ignored', function () {
    $user = User::factory()->create();
    listedRequest($user, 'Depto A');
    listedRequest($user, 'Depto B', ['status' => RequestStatus::Processed]);

    $this->actingAs($user)
        ->get(route('reimbursements.index', ['status' => 'inexistente', 'de' => '2026-02-31', 'ate' => 'ontem']))
        ->assertOk()
        ->assertSee('Depto A')
        ->assertSee('Depto B');
});

test('the filters work from a plain url', function () {
    $user = User::factory()->create();
    listedRequest($user, 'Depto com falha', ['status' => RequestStatus::Failed]);
    listedRequest($user, 'Depto processado', ['status' => RequestStatus::Processed]);

    $this->actingAs($user)
        ->get(route('reimbursements.index', ['status' => 'failed']))
        ->assertOk()
        ->assertSee('Depto com falha')
        ->assertDontSee('Depto processado');
});

test('clearing the filters shows everything again', function () {
    $user = User::factory()->create();
    listedRequest($user, 'Depto A', ['status' => RequestStatus::Failed]);
    listedRequest($user, 'Depto B', ['status' => RequestStatus::Processed]);

    Livewire::actingAs($user)->withQueryParams(['status' => 'failed'])->test(LIST_PAGE)
        ->assertDontSee('Depto B')
        ->call('clearFilters')
        ->assertSet('status', '')
        ->assertSee('Depto A')
        ->assertSee('Depto B');
});

test('an empty result explains that the filters found nothing', function () {
    $user = User::factory()->create();
    listedRequest($user, 'Depto A');

    Livewire::actingAs($user)->withQueryParams(['status' => 'failed'])->test(LIST_PAGE)
        ->assertSee('Nenhuma solicitação encontrada com esses filtros.');
});

/*
|--------------------------------------------------------------------------
| Colunas
|--------------------------------------------------------------------------
*/

test('shows the processing completion date only when it exists', function () {
    $user = User::factory()->create();
    listedRequest($user, 'Depto Aguardando', [
        'status' => RequestStatus::Pending,
        'created_at' => '2026-03-01 09:00:00',
    ]);
    listedRequest($user, 'Depto Processada', [
        'status' => RequestStatus::Processed,
        'created_at' => '2026-03-02 09:00:00',
        'processed_at' => '2026-03-10 14:35:00',
    ]);

    // Mais recente primeiro: a processada mostra a data; a aguardando, um traço.
    Livewire::actingAs($user)->test(LIST_PAGE)
        ->assertSee('Concluída em')
        ->assertSeeInOrder([
            'Depto Processada', 'Processada', '10/03/2026 14:35',
            'Depto Aguardando', 'Aguardando processamento', '—',
        ]);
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

    $firstPage = Livewire::actingAs($user)->test(LIST_PAGE);
    $firstPage->assertSeeInOrder(['Item 15', 'Item 14', 'Item 06'])->assertDontSee('Item 05');
    expect($firstPage->instance()->requests->total())->toBe(15)
        ->and($firstPage->instance()->requests->lastPage())->toBe(2);

    Livewire::actingAs($user)->withQueryParams(['page' => 2])->test(LIST_PAGE)
        ->assertSeeInOrder(['Item 05', 'Item 01'])
        ->assertDontSee('Item 06');
});

test('changing a filter goes back to the first page', function () {
    $user = User::factory()->create();
    ReimbursementRequest::factory()->for($user)->count(12)->failed()->create();

    Livewire::actingAs($user)->withQueryParams(['page' => 2])->test(LIST_PAGE)
        ->assertSet('paginators.page', 2)
        ->set('status', 'failed')
        ->assertSet('paginators.page', 1);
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

    $response = $this->actingAs($user)->get(route('reimbursements.index'))->assertOk();

    $polls ? $response->assertSee('wire:poll', false) : $response->assertDontSee('wire:poll', false);
})->with([
    'rascunho' => [RequestStatus::Draft, false],
    'aguardando' => [RequestStatus::Pending, true],
    'processando' => [RequestStatus::Processing, true],
    'processada' => [RequestStatus::Processed, false],
    'falha' => [RequestStatus::Failed, false],
]);
