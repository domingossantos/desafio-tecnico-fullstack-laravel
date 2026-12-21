<?php

namespace App\Models;

use App\Enums\AttemptStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProcessingAttempt extends Model
{
    protected $fillable = [
        'reimbursement_request_id',
        'attempt',
        'status',
        'error_message',
        'started_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'attempt' => 'integer',
            'status' => AttemptStatus::class,
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function reimbursementRequest(): BelongsTo
    {
        return $this->belongsTo(ReimbursementRequest::class);
    }
}
