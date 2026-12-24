<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Expense extends Model
{
    use HasFactory;

    public const CATEGORIES = ['Alimentação', 'Transporte', 'Hospedagem', 'Material de escritório', 'Outros'];

    protected $fillable = ['category', 'description', 'expense_date', 'amount_cents', 'receipt_number', 'notes'];

    protected function casts(): array
    {
        return ['expense_date' => 'date', 'rejection_reasons' => 'array'];
    }

    public function reimbursement(): BelongsTo
    {
        return $this->belongsTo(Reimbursement::class);
    }
}
