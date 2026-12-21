<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('despesas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('solicitacao_reembolso_id')->constrained('solicitacoes_reembolso')->cascadeOnDelete();
            $table->foreignId('categoria_id')->nullable()->constrained('categorias_despesa')->restrictOnDelete();
            $table->text('descricao')->nullable();
            $table->date('data_despesa')->nullable();
            $table->bigInteger('valor_centavos')->nullable();
            $table->string('numero_comprovante')->nullable();
            $table->text('observacoes')->nullable();
            $table->string('resultado', 16)->nullable();
            $table->timestamps();

            $table->index('categoria_id');
            $table->index(['solicitacao_reembolso_id', 'numero_comprovante'], 'despesas_solicitacao_comprovante_idx');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE despesas
                ADD CONSTRAINT despesas_valor_check CHECK (valor_centavos BETWEEN 1 AND 999999999999),
                ADD CONSTRAINT despesas_resultado_check CHECK (resultado IN ('aprovada', 'reprovada'))
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('despesas');
    }
};
