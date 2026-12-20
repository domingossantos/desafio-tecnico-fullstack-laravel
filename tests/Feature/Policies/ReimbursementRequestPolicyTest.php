<?php

use App\Models\ReimbursementRequest;
use App\Models\User;
use App\Policies\ReimbursementRequestPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;

uses(RefreshDatabase::class);

dataset('statuses de solicitação', [
    'rascunho' => 'draft',
    'aguardando' => 'pending',
    'processando' => 'processing',
    'processada' => 'processed',
    'falha' => 'failed',
]);

test('Policy de ReimbursementRequest é descoberta automaticamente pelo Gate', function () {
    expect(Gate::getPolicyFor(ReimbursementRequest::class))
        ->toBeInstanceOf(ReimbursementRequestPolicy::class);
});

test('dono pode visualizar a própria solicitação em qualquer status', function (string $status) {
    $owner = User::factory()->create();
    $request = ReimbursementRequest::factory()->forUser($owner)->{$status}()->create();

    expect(Gate::forUser($owner)->allows('view', $request))->toBeTrue();
})->with('statuses de solicitação');

test('outro usuário não pode visualizar a solicitação em nenhum status', function (string $status) {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $request = ReimbursementRequest::factory()->forUser($owner)->{$status}()->create();

    expect(Gate::forUser($other)->denies('view', $request))->toBeTrue()
        ->and(Gate::forUser($other)->allows('view', $request))->toBeFalse();
})->with('statuses de solicitação');

test('convidado não pode visualizar a solicitação em nenhum status', function (string $status) {
    $owner = User::factory()->create();
    $request = ReimbursementRequest::factory()->forUser($owner)->{$status}()->create();

    expect(Gate::allows('view', $request))->toBeFalse();
})->with('statuses de solicitação');

test('dono pode atualizar e enviar somente solicitação em rascunho', function () {
    $owner = User::factory()->create();
    $request = ReimbursementRequest::factory()->forUser($owner)->draft()->create();

    expect(Gate::forUser($owner)->allows('update', $request))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('submit', $request))->toBeTrue();
});

test('dono não pode atualizar nem enviar solicitação fora de rascunho', function (string $status) {
    $owner = User::factory()->create();
    $request = ReimbursementRequest::factory()->forUser($owner)->{$status}()->create();

    expect(Gate::forUser($owner)->denies('update', $request))->toBeTrue()
        ->and(Gate::forUser($owner)->denies('submit', $request))->toBeTrue();
})->with([
    'aguardando' => 'pending',
    'processando' => 'processing',
    'processada' => 'processed',
    'falha' => 'failed',
]);

test('outro usuário não pode atualizar nem enviar em nenhum status', function (string $status) {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $request = ReimbursementRequest::factory()->forUser($owner)->{$status}()->create();

    expect(Gate::forUser($other)->denies('update', $request))->toBeTrue()
        ->and(Gate::forUser($other)->denies('submit', $request))->toBeTrue();
})->with('statuses de solicitação');

test('dono pode reprocessar somente solicitação com falha', function () {
    $owner = User::factory()->create();
    $request = ReimbursementRequest::factory()->forUser($owner)->failed()->create();

    expect(Gate::forUser($owner)->allows('retry', $request))->toBeTrue();
});

test('dono não pode reprocessar solicitação fora de falha', function (string $status) {
    $owner = User::factory()->create();
    $request = ReimbursementRequest::factory()->forUser($owner)->{$status}()->create();

    expect(Gate::forUser($owner)->denies('retry', $request))->toBeTrue();
})->with([
    'rascunho' => 'draft',
    'aguardando' => 'pending',
    'processando' => 'processing',
    'processada' => 'processed',
]);

test('outro usuário não pode reprocessar em nenhum status', function (string $status) {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $request = ReimbursementRequest::factory()->forUser($owner)->{$status}()->create();

    expect(Gate::forUser($other)->denies('retry', $request))->toBeTrue();
})->with('statuses de solicitação');

test('convidado não pode executar nenhuma habilidade', function (string $status) {
    $owner = User::factory()->create();
    $request = ReimbursementRequest::factory()->forUser($owner)->{$status}()->create();

    expect(Gate::allows('view', $request))->toBeFalse()
        ->and(Gate::allows('update', $request))->toBeFalse()
        ->and(Gate::allows('submit', $request))->toBeFalse()
        ->and(Gate::allows('retry', $request))->toBeFalse();
})->with('statuses de solicitação');
