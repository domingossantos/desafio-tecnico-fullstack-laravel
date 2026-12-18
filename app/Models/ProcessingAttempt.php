<?php

namespace App\Models;

use App\Enums\AttemptStatus;
use Database\Factories\ProcessingAttemptFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property AttemptStatus $status
 */
class ProcessingAttempt extends Model
{
    /** @use HasFactory<ProcessingAttemptFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'attempt',
        'status',
        'started_at',
        'finished_at',
        'error',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attempt' => 'integer',
            'status' => AttemptStatus::class,
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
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
