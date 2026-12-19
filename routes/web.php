<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ReimbursementRequestController;
use Illuminate\Support\Facades\Route;

// A raiz não tem página própria: leva ao dashboard (logado) ou ao login.
Route::get('/', fn () => redirect()->route(auth()->check() ? 'dashboard' : 'login'))->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::get('solicitacoes', [ReimbursementRequestController::class, 'index'])->name('reimbursements.index');
    Route::get('solicitacoes/nova', [ReimbursementRequestController::class, 'create'])->name('reimbursements.create');
    Route::post('solicitacoes', [ReimbursementRequestController::class, 'store'])->name('reimbursements.store');
    Route::get('solicitacoes/{reimbursementRequest}', [ReimbursementRequestController::class, 'show'])
        ->whereNumber('reimbursementRequest')->name('reimbursements.show');

    // Formulário em etapas de um rascunho: 1. solicitante, 2. despesas, 3. revisão e envio.
    Route::get('solicitacoes/{reimbursementRequest}/editar', [ReimbursementRequestController::class, 'edit'])->whereNumber('reimbursementRequest')->name('reimbursements.edit');
    Route::put('solicitacoes/{reimbursementRequest}', [ReimbursementRequestController::class, 'update'])->whereNumber('reimbursementRequest')->name('reimbursements.update');
    Route::put('solicitacoes/{reimbursementRequest}/despesas', [ReimbursementRequestController::class, 'updateExpenses'])->whereNumber('reimbursementRequest')->name('reimbursements.expenses.update');
    Route::post('solicitacoes/{reimbursementRequest}/enviar', [ReimbursementRequestController::class, 'submit'])->whereNumber('reimbursementRequest')->name('reimbursements.submit');

    // Falha técnica: devolve a solicitação para a fila.
    Route::post('solicitacoes/{reimbursementRequest}/reprocessar', [ReimbursementRequestController::class, 'retry'])->whereNumber('reimbursementRequest')->name('reimbursements.retry');
});

require __DIR__.'/settings.php';
