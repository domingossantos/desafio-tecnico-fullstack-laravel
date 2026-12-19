<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\ExpenseCategory;
use App\Enums\ExpenseResult;
use App\Enums\RejectionReason;
use Database\Factories\ExpenseFactory;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * @property ExpenseCategory $category
 * @property ExpenseResult|null $result
 * @property Collection<int, RejectionReason>|null $rejection_reasons
 * @property string $amount Valor no formato "1.234,56" (gravado em amount_cents)
 */
class Expense extends Model
{
    /** @use HasFactory<ExpenseFactory> */
    use HasFactory;

    /**
     * Resultado e motivos de reprovação são definidos pelo processamento.
     *
     * @var list<string>
     */
    protected $fillable = [
        'category',
        'description',
        'spent_on',
        'amount',
        'receipt_number',
        'notes',
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'category' => ExpenseCategory::class,
            'spent_on' => 'date',
            'amount_cents' => 'integer',
            'amount' => MoneyCast::class,
            'result' => ExpenseResult::class,
            'rejection_reasons' => AsEnumCollection::of(RejectionReason::class),
        ];
    }

    /**
     * @return BelongsTo<ReimbursementRequest, $this>
     */
    public function reimbursementRequest(): BelongsTo
    {
        return $this->belongsTo(ReimbursementRequest::class);
    }
}
