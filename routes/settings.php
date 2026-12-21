<?php

use App\Http\Controllers\Settings\AparenciaController;
use App\Http\Controllers\Settings\DadosDemonstracaoController;
use App\Http\Controllers\Settings\PasswordController;
use App\Http\Controllers\Settings\PerfilUsuarioController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [PerfilUsuarioController::class, 'editar'])->name('profile.edit');
    Route::patch('settings/profile', [PerfilUsuarioController::class, 'atualizar'])->name('profile.update');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [PerfilUsuarioController::class, 'excluir'])->name('profile.destroy');

    Route::get('settings/password', [PasswordController::class, 'editar'])->name('user-password.edit');

    Route::put('settings/password', [PasswordController::class, 'atualizar'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/appearance')->name('appearance.edit');
    Route::patch('settings/appearance', [AparenciaController::class, 'atualizar'])->name('appearance.update');

    Route::middleware('can:gerar-dados-demonstracao')->group(function () {
        Route::get('settings/dados-demonstracao', [DadosDemonstracaoController::class, 'editar'])->name('dados-demonstracao.editar');
        Route::post('settings/dados-demonstracao', [DadosDemonstracaoController::class, 'gerar'])->name('dados-demonstracao.gerar');
    });
});
