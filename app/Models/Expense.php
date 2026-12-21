<?php

namespace App\Models;

use App\Enums\ExpenseStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Expense extends Model
{
    protected $fillable = [
        'reimbursement_request_id',
        'category',
        'description',
        'expense_date',
        'amount',
        'receipt_number',
        'notes',
    ];

    // status e rejection_reasons são definidos apenas pela análise assíncrona.

    protected function casts(): array
    {
        return [
            'expense_date' => 'date',
            'amount' => 'decimal:2',
            'status' => ExpenseStatus::class,
            'rejection_reasons' => 'array',
        ];
    }
}
