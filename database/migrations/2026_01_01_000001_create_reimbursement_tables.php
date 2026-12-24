<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reimbursements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->ulid('protocol')->unique();
            $table->string('status', 20)->default('draft');
            $table->unsignedTinyInteger('current_step')->default(1);

            $table->string('requester_name', 150)->nullable();
            $table->string('cpf', 11)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('department', 100)->nullable();
            $table->text('justification')->nullable();

            $table->unsignedBigInteger('total_cents')->default(0);
            $table->unsignedBigInteger('approved_cents')->nullable();
            $table->unsignedBigInteger('rejected_cents')->nullable();
            $table->unsignedInteger('approved_count')->nullable();
            $table->unsignedInteger('rejected_count')->nullable();

            // run_uuid identifica o envio atual; processing_token, a execução atual.
            $table->uuid('run_uuid')->nullable();
            $table->uuid('processing_token')->nullable();

            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['user_id', 'status', 'created_at']);
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reimbursement_id')->constrained()->cascadeOnDelete();
            // Anuláveis porque um rascunho pode estar incompleto.
            $table->string('category', 60)->nullable();
            $table->string('description', 255)->nullable();
            $table->date('expense_date')->nullable();
            $table->unsignedBigInteger('amount_cents')->nullable();
            $table->string('receipt_number', 60)->nullable();
            $table->text('notes')->nullable();
            $table->string('result', 10)->nullable();
            $table->json('rejection_reasons')->nullable();
            $table->timestamps();
        });

        Schema::create('processing_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reimbursement_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('attempt_number');
            $table->uuid('run_uuid');
            $table->uuid('token')->unique();
            $table->string('status', 15);
            $table->text('error_message')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();

            $table->unique(['reimbursement_id', 'attempt_number']);
        });

        // Sintaxe aceita por PostgreSQL e MySQL 8.
        if (in_array(DB::getDriverName(), ['pgsql', 'mysql'], true)) {
            DB::statement("ALTER TABLE reimbursements ADD CONSTRAINT reimbursements_status_check CHECK (status IN ('draft','pending','processing','processed','failed'))");
            DB::statement('ALTER TABLE expenses ADD CONSTRAINT expenses_amount_check CHECK (amount_cents IS NULL OR amount_cents > 0)');
            DB::statement("ALTER TABLE expenses ADD CONSTRAINT expenses_result_check CHECK (result IS NULL OR result IN ('approved','rejected'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('processing_attempts');
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('reimbursements');
    }
};
