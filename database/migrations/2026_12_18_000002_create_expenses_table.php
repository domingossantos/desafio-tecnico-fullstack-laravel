<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reimbursement_request_id')->index()->constrained()->cascadeOnDelete();
            $table->string('category', 30);
            $table->string('description');
            $table->date('spent_on');
            $table->bigInteger('amount_cents');
            $table->string('receipt_number');
            $table->text('notes')->nullable();
            $table->string('result', 20)->nullable();
            $table->jsonb('rejection_reasons')->nullable();
            $table->timestamps();
        });

        DB::statement('ALTER TABLE expenses ADD CONSTRAINT expenses_amount_cents_positive CHECK (amount_cents > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
    }
};
