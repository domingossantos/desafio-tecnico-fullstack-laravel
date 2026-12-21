<?php

namespace App\Models;

use App\Enums\RequestStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReimbursementRequest extends Model
{
    protected $fillable = [
        'user_id',
        'department_id',
        'justification',
    ];

    // status, totais e datas de processamento NÃO são mass assignable:
    // só o fluxo da aplicação (Actions/Job) os altera.

    protected function casts(): array
    {
        return [
            'status' => RequestStatus::class,
            'total_requested' => 'decimal:2',
            'total_approved' => 'decimal:2',
            'total_rejected' => 'decimal:2',
            'approved_count' => 'integer',
            'rejected_count' => 'integer',
            'submitted_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(ProcessingAttempt::class)->orderBy('attempt');
    }
}
