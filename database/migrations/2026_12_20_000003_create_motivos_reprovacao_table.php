<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('motivos_reprovacao', function (Blueprint $table) {
            $table->id();
            $table->foreignId('despesa_id')->constrained('despesas')->cascadeOnDelete();
            $table->string('codigo', 50);
            $table->text('mensagem');
            $table->timestamps();

            $table->unique(['despesa_id', 'codigo']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE motivos_reprovacao
                ADD CONSTRAINT motivos_reprovacao_codigo_check CHECK (btrim(codigo) <> ''),
                ADD CONSTRAINT motivos_reprovacao_mensagem_check CHECK (btrim(mensagem) <> '')
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('motivos_reprovacao');
    }
};
