<?php

use App\Http\Controllers\CategoriaDespesaController;
use App\Http\Controllers\SolicitacaoReembolsoController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('login'))->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [SolicitacaoReembolsoController::class, 'listar'])->name('dashboard');
    Route::get('solicitacoes/nova', [SolicitacaoReembolsoController::class, 'nova'])->name('solicitacoes.nova');
    Route::get('solicitacoes/{solicitacao}/detalhes', [SolicitacaoReembolsoController::class, 'detalhes'])
        ->whereUlid('solicitacao')->name('solicitacoes.detalhes');
    Route::post('solicitacoes/{protocolo}/identificacao', [SolicitacaoReembolsoController::class, 'salvarIdentificacao'])
        ->whereUlid('protocolo')->name('solicitacoes.salvar-identificacao');
    Route::get('solicitacoes/{solicitacao}/identificacao', [SolicitacaoReembolsoController::class, 'identificacao'])->whereUlid('solicitacao')->name('solicitacoes.identificacao');
    Route::get('solicitacoes/{solicitacao}/continuar', [SolicitacaoReembolsoController::class, 'continuar'])->whereUlid('solicitacao')->name('solicitacoes.continuar');
    Route::get('solicitacoes/{solicitacao}/despesas', [SolicitacaoReembolsoController::class, 'despesas'])->whereUlid('solicitacao')->name('solicitacoes.despesas');

    Route::post('solicitacoes/{protocolo}/despesas', [SolicitacaoReembolsoController::class, 'salvarDespesas'])
        ->whereUlid('protocolo')->name('solicitacoes.salvar-despesas');
    Route::get('solicitacoes/{solicitacao}/revisao', [SolicitacaoReembolsoController::class, 'revisao'])->whereUlid('solicitacao')->name('solicitacoes.revisao');
    Route::post('solicitacoes/{protocolo}/confirmar', [SolicitacaoReembolsoController::class, 'confirmar'])
        ->whereUlid('protocolo')->name('solicitacoes.confirmar');
    Route::post('solicitacoes/{protocolo}/reprocessar', [SolicitacaoReembolsoController::class, 'reprocessar'])
        ->whereUlid('protocolo')->name('solicitacoes.reprocessar');
    Route::post('solicitacoes/reprocessar-em-lote', [SolicitacaoReembolsoController::class, 'reprocessarEmLote'])
        ->name('solicitacoes.reprocessar-em-lote');

    Route::post('categorias-despesa', [CategoriaDespesaController::class, 'cadastrar'])->name('categorias.cadastrar');
    Route::patch('categorias-despesa/{categoria}', [CategoriaDespesaController::class, 'atualizar'])->whereNumber('categoria')->name('categorias.atualizar');
    Route::delete('categorias-despesa/{categoria}', [CategoriaDespesaController::class, 'excluir'])->whereNumber('categoria')->name('categorias.excluir');
});

require __DIR__.'/settings.php';
