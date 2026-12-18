<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reimbursement_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('protocol')->nullable()->unique();
            $table->string('status', 20)->default('draft');
            $table->string('requester_name');
            $table->char('cpf', 11);
            $table->string('email');
            $table->string('department');
            $table->text('justification');
            $table->bigInteger('total_requested_cents')->default(0);
            $table->bigInteger('total_approved_cents')->default(0);
            $table->bigInteger('total_rejected_cents')->default(0);
            $table->integer('approved_count')->default(0);
            $table->integer('rejected_count')->default(0);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status', 'created_at']);
        });

        DB::statement("ALTER TABLE reimbursement_requests ADD CONSTRAINT reimbursement_requests_cpf_digits CHECK (cpf ~ '^[0-9]{11}$')");
    }

    public function down(): void
    {
        Schema::dropIfExists('reimbursement_requests');
    }
};
