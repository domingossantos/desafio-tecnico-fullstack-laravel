<?php

use App\Enums\AttemptStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('processing_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reimbursement_request_id');

            $table->unsignedInteger('attempt');
            $table->enum('status', array_column(AttemptStatus::cases(), 'value'))->default(AttemptStatus::Started->value);
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();

            // Uma linha por tentativa de cada solicitação.
            $table->unique(['reimbursement_request_id', 'attempt']);

            $table->foreign('reimbursement_request_id')
                ->references('id')
                ->on('reimbursement_requests')
                ->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('processing_attempts');
    }
};
