<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ReimbursementRequestController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => auth()->check() ? to_route('dashboard') : to_route('login'))->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::get('reimbursement-requests', [ReimbursementRequestController::class, 'index'])
        ->name('reimbursement-requests.index');
    Route::get('reimbursement-requests/create', [ReimbursementRequestController::class, 'create'])
        ->name('reimbursement-requests.create');
    Route::post('reimbursement-requests', [ReimbursementRequestController::class, 'store'])
        ->name('reimbursement-requests.store');
    Route::get('reimbursement-requests/{reimbursementRequest}/edit', [ReimbursementRequestController::class, 'edit'])
        ->middleware('can:update,reimbursementRequest')
        ->whereUuid('reimbursementRequest')
        ->name('reimbursement-requests.edit');
    Route::put('reimbursement-requests/{reimbursementRequest}', [ReimbursementRequestController::class, 'update'])
        ->middleware('can:update,reimbursementRequest')
        ->whereUuid('reimbursementRequest')
        ->name('reimbursement-requests.update');
    Route::post('reimbursement-requests/{reimbursementRequest}/submit', [ReimbursementRequestController::class, 'submit'])
        ->middleware('can:submit,reimbursementRequest')
        ->whereUuid('reimbursementRequest')
        ->name('reimbursement-requests.submit');
    Route::get('reimbursement-requests/{reimbursementRequest}', [ReimbursementRequestController::class, 'show'])
        ->middleware('can:view,reimbursementRequest')
        ->whereUuid('reimbursementRequest')
        ->name('reimbursement-requests.show');
    Route::post('reimbursement-requests/{reimbursementRequest}/retry', [ReimbursementRequestController::class, 'retry'])
        ->middleware('can:retry,reimbursementRequest')
        ->whereUuid('reimbursementRequest')
        ->name('reimbursement-requests.retry');
});

require __DIR__.'/settings.php';
