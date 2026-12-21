<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('solicitacoes_reembolso', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('users')->cascadeOnDelete();
            $table->string('protocolo', 26)->unique();
            $table->string('nome_solicitante')->nullable();
            $table->string('cpf', 11)->nullable();
            $table->string('email')->nullable();
            $table->string('departamento')->nullable();
            $table->text('justificativa')->nullable();
            $table->string('situacao', 32)->default('rascunho');
            $table->smallInteger('etapa_atual')->default(1);
            $table->integer('ciclo_processamento')->default(0);
            $table->bigInteger('total_solicitado_centavos')->default(0);
            $table->bigInteger('total_aprovado_centavos')->nullable();
            $table->bigInteger('total_reprovado_centavos')->nullable();
            $table->integer('quantidade_aprovada')->nullable();
            $table->integer('quantidade_reprovada')->nullable();
            $table->timestamp('enviada_em')->nullable();
            $table->timestamp('concluida_em')->nullable();
            $table->timestamps();

            $table->index(['usuario_id', 'created_at', 'id'], 'solicitacoes_reembolso_usuario_data_idx');
            $table->index(['usuario_id', 'situacao', 'created_at', 'id'], 'solicitacoes_reembolso_usuario_situacao_data_idx');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE solicitacoes_reembolso
                ADD CONSTRAINT solicitacoes_reembolso_protocolo_check CHECK (char_length(protocolo) = 26),
                ADD CONSTRAINT solicitacoes_reembolso_cpf_check CHECK (cpf ~ '^[0-9]{11}$'),
                ADD CONSTRAINT solicitacoes_reembolso_situacao_check CHECK (situacao IN ('rascunho', 'aguardando_processamento', 'processando', 'processada', 'falha')),
                ADD CONSTRAINT solicitacoes_reembolso_etapa_check CHECK (etapa_atual IN (1, 2, 3)),
                ADD CONSTRAINT solicitacoes_reembolso_ciclo_check CHECK (ciclo_processamento >= 0),
                ADD CONSTRAINT solicitacoes_reembolso_total_solicitado_check CHECK (total_solicitado_centavos BETWEEN 0 AND 999999999999),
                ADD CONSTRAINT solicitacoes_reembolso_total_aprovado_check CHECK (total_aprovado_centavos BETWEEN 0 AND 999999999999),
                ADD CONSTRAINT solicitacoes_reembolso_total_reprovado_check CHECK (total_reprovado_centavos BETWEEN 0 AND 999999999999),
                ADD CONSTRAINT solicitacoes_reembolso_qtd_aprovada_check CHECK (quantidade_aprovada >= 0),
                ADD CONSTRAINT solicitacoes_reembolso_qtd_reprovada_check CHECK (quantidade_reprovada >= 0)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('solicitacoes_reembolso');
    }
};
