<?php

use App\Enums\ExpenseStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reimbursement_request_id');

            $table->string('category', 100);
            $table->string('description');
            $table->date('expense_date');
            $table->decimal('amount', 12, 2);
            $table->string('receipt_number', 100);
            $table->text('notes')->nullable();
            $table->enum('status', array_column(ExpenseStatus::cases(), 'value'))->default(ExpenseStatus::PENDING->value);
            // Motivos da reprovação definidos pela análise assíncrona (RF04), ex.: ["amount_exceeded"]
            $table->json('rejection_reasons')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();

            // index, não unique: comprovante repetido e várias despesas com o mesmo
            // status na solicitação são válidos (a duplicidade é regra da análise, RF04).
            $table->index(['reimbursement_request_id', 'receipt_number']);
            $table->index(['reimbursement_request_id', 'status']);

            $table->foreign('reimbursement_request_id')
                ->references('id')
                ->on('reimbursement_requests')
                ->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
    }
};
