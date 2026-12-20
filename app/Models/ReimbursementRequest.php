<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\RequestStatus;
use Database\Factories\ReimbursementRequestFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReimbursementRequest extends Model
{
    /** @use HasFactory<ReimbursementRequestFactory> */
    use HasFactory, HasUuids;

    protected $primaryKey = 'uuid';

    protected $keyType = 'string';

    public $incrementing = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'requester_name',
        'cpf',
        'email',
        'department',
        'justification',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'id',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'draft',
    ];

    /**
     * @var list<string>
     */
    protected $appends = [
        'total_requested',
        'total_approved',
        'total_rejected',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => RequestStatus::class,
            'total_requested_cents' => 'integer',
            'total_approved_cents' => 'integer',
            'total_rejected_cents' => 'integer',
            'approved_count' => 'integer',
            'rejected_count' => 'integer',
            'total_requested' => MoneyCast::class,
            'total_approved' => MoneyCast::class,
            'total_rejected' => MoneyCast::class,
            'submitted_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'uuid');
    }

    /**
     * @return HasMany<Expense, $this>
     */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class, 'reimbursement_request_id', 'uuid');
    }

    /**
     * @return HasMany<ProcessingAttempt, $this>
     */
    public function processingAttempts(): HasMany
    {
        return $this->hasMany(ProcessingAttempt::class, 'reimbursement_request_id', 'uuid');
    }
}
