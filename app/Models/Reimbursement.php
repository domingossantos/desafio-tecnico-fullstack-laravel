<?php

namespace App\Models;

use App\Enums\ReimbursementStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Reimbursement extends Model
{
    use HasFactory;

    protected $fillable = ['requester_name', 'cpf', 'email', 'department', 'justification'];

    protected $attributes = ['status' => 'draft', 'current_step' => 1, 'total_cents' => 0];

    protected function casts(): array
    {
        return [
            'status' => ReimbursementStatus::class,
            'submitted_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $model) => $model->protocol ??= (string) Str::ulid());
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class)->orderBy('id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(ProcessingAttempt::class)->orderBy('attempt_number');
    }

    public function isDraft(): bool
    {
        return $this->status === ReimbursementStatus::Draft;
    }
}
