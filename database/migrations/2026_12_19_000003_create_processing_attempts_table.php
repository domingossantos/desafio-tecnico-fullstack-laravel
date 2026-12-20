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
        Schema::create('processing_attempts', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->uuid('reimbursement_request_id')->index();
            $table->unsignedInteger('attempt');
            $table->string('status', 20);
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();

            $table->foreign('reimbursement_request_id')
                ->references('uuid')
                ->on('reimbursement_requests')
                ->cascadeOnDelete();

            $table->unique(['reimbursement_request_id', 'attempt']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE processing_attempts
            ADD CONSTRAINT processing_attempts_status_check
            CHECK (status IN ('running', 'succeeded', 'failed'))
        SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('processing_attempts');
    }
};
