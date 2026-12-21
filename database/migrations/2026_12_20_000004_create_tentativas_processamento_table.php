<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tentativas_processamento', function (Blueprint $table) {
            $table->id();
            $table->foreignId('solicitacao_reembolso_id')->constrained('solicitacoes_reembolso')->cascadeOnDelete();
            $table->integer('ciclo');
            $table->smallInteger('numero_tentativa');
            $table->string('situacao', 16)->default('em_andamento');
            $table->date('data_referencia');
            $table->timestamp('iniciada_em');
            $table->timestamp('finalizada_em')->nullable();
            $table->text('erro')->nullable();
            $table->timestamps();

            $table->unique(['solicitacao_reembolso_id', 'ciclo', 'numero_tentativa'], 'tentativas_processamento_solicitacao_ciclo_numero_unique');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE tentativas_processamento
                ADD CONSTRAINT tentativas_processamento_ciclo_check CHECK (ciclo > 0),
                ADD CONSTRAINT tentativas_processamento_numero_check CHECK (numero_tentativa > 0),
                ADD CONSTRAINT tentativas_processamento_situacao_check CHECK (situacao IN ('em_andamento', 'sucesso', 'falha', 'interrompida')),
                ADD CONSTRAINT tentativas_processamento_datas_check CHECK (
                    (situacao = 'em_andamento' AND finalizada_em IS NULL)
                    OR (
                        situacao IN ('sucesso', 'falha', 'interrompida')
                        AND finalizada_em IS NOT NULL
                        AND finalizada_em >= iniciada_em
                    )
                )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('tentativas_processamento');
    }
};
