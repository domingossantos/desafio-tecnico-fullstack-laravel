<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('reimbursement_requests', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->uuid('user_id');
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

            $table->foreign('user_id')
                ->references('uuid')
                ->on('users')
                ->restrictOnDelete();

            $table->index(['user_id', 'status', 'created_at']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE reimbursement_requests
            ADD CONSTRAINT reimbursement_requests_cpf_format_check
            CHECK (cpf ~ '^[0-9]{11}$')
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE reimbursement_requests
            ADD CONSTRAINT reimbursement_requests_status_check
            CHECK (status IN ('draft', 'pending', 'processing', 'processed', 'failed'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE reimbursement_requests
            ADD CONSTRAINT reimbursement_requests_totals_non_negative_check
            CHECK (
                total_requested_cents >= 0
                AND total_approved_cents >= 0
                AND total_rejected_cents >= 0
            )
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE reimbursement_requests
            ADD CONSTRAINT reimbursement_requests_counts_non_negative_check
            CHECK (approved_count >= 0 AND rejected_count >= 0)
        SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('reimbursement_requests');
    }
};
