<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\ExpenseCategory;
use App\Enums\ExpenseResult;
use App\Enums\RejectionReason;
use Database\Factories\ExpenseFactory;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Expense extends Model
{
    /** @use HasFactory<ExpenseFactory> */
    use HasFactory, HasUuids;

    protected $primaryKey = 'uuid';

    protected $keyType = 'string';

    public $incrementing = false;

    /**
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
     * @var list<string>
     */
    protected $hidden = [
        'id',
    ];

    /**
     * @var list<string>
     */
    protected $appends = [
        'amount',
    ];

    /**
     * @return array<string, string>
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
        return $this->belongsTo(ReimbursementRequest::class, 'reimbursement_request_id', 'uuid');
    }
}
