<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reimbursement_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
            $table->unsignedBigInteger('department_id')->nullable();
            $table->text('justification')->nullable();

            // draft | pending | processing | processed | failed (RF05)
            $table->string('status', 20)->default('draft');

            // Resultado da análise assíncrona (preenchido ao processar, RF04)
            $table->decimal('total_requested', 12, 2)->default(0);
            $table->decimal('total_approved', 12, 2)->nullable();
            $table->decimal('total_rejected', 12, 2)->nullable();
            $table->unsignedInteger('approved_count')->nullable();
            $table->unsignedInteger('rejected_count')->nullable();
            $table->timestamp('processed_at')->nullable();

            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->foreign('user_id')->references('id')->on('users')->onDelete('restrict');
            $table->foreign('department_id')->references('id')->on('departments')->onDelete('restrict');

            // Listagem do usuário filtrada por situação e por período (RF06)
            $table->index(['user_id', 'status']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reimbursement_requests');
    }
};
