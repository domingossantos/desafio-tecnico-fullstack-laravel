<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categorias_despesa', function (Blueprint $table) {
            $table->id();
            $table->string('nome', 100);
            $table->timestamps();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE categorias_despesa
                ADD CONSTRAINT categorias_despesa_nome_check CHECK (nome = btrim(nome) AND nome <> '')
            SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX categorias_despesa_nome_unique ON categorias_despesa (lower(btrim(nome)))
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('categorias_despesa');
    }
};
