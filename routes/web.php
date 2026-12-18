<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ReimbursementRequestController;
use Illuminate\Support\Facades\Route;

// A raiz não tem página própria: leva ao dashboard (logado) ou ao login.
Route::get('/', fn () => redirect()->route(auth()->check() ? 'dashboard' : 'login'))->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::get('solicitacoes', [ReimbursementRequestController::class, 'index'])->name('reimbursements.index');
    Route::livewire('solicitacoes/nova', 'pages::reimbursements.form')->name('reimbursements.create');
    Route::livewire('solicitacoes/{reimbursementRequest}', 'pages::reimbursements.show')->whereNumber('reimbursementRequest')->name('reimbursements.show');
    Route::livewire('solicitacoes/{reimbursementRequest}/editar', 'pages::reimbursements.form')->whereNumber('reimbursementRequest')->name('reimbursements.edit');
});

require __DIR__.'/settings.php';
