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
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->uuid('reimbursement_request_id')->index();
            $table->string('category', 30);
            $table->string('description');
            $table->date('spent_on');
            $table->bigInteger('amount_cents');
            $table->string('receipt_number');
            $table->text('notes')->nullable();
            $table->string('result', 20)->nullable()->index();
            $table->jsonb('rejection_reasons')->nullable();
            $table->timestamps();

            $table->foreign('reimbursement_request_id')
                ->references('uuid')
                ->on('reimbursement_requests')
                ->cascadeOnDelete();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE expenses
            ADD CONSTRAINT expenses_amount_cents_positive_check
            CHECK (amount_cents > 0)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE expenses
            ADD CONSTRAINT expenses_result_check
            CHECK (result IS NULL OR result IN ('approved', 'rejected'))
        SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('expenses');
    }
};
