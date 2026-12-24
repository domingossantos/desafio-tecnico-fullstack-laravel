<?php

use App\Http\Controllers\AuthController;
use App\Livewire\ReimbursementDetail;
use App\Livewire\ReimbursementList;
use App\Livewire\ReimbursementWizard;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/solicitacoes');

Route::middleware('guest')->group(function () {
    Route::view('/login', 'auth.login')->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1');
    Route::view('/cadastro', 'auth.register')->name('register');
    Route::post('/cadastro', [AuthController::class, 'register'])->middleware('throttle:6,1');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/solicitacoes', ReimbursementList::class)->name('reimbursements.index');
    Route::get('/solicitacoes/nova', ReimbursementWizard::class)->name('reimbursements.create');
    Route::get('/solicitacoes/{reimbursement}', ReimbursementDetail::class)->name('reimbursements.show');
    Route::get('/solicitacoes/{reimbursement}/editar', ReimbursementWizard::class)->name('reimbursements.edit');
});
