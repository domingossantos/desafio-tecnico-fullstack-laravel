<?php

use App\Enums\RequestStatus;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', fn () => view('dashboard', [
        'drafts' => auth()->user()->reimbursementRequests()
            ->where('status', RequestStatus::Draft)
            ->latest('updated_at')
            ->get(),
    ]))->name('dashboard');

    Route::livewire('solicitacoes/nova', 'pages::reimbursements.form')->name('reimbursements.create');
    Route::livewire('solicitacoes/{reimbursementRequest}/editar', 'pages::reimbursements.form')->name('reimbursements.edit');
});

require __DIR__.'/settings.php';
