<?php

namespace App\Models;

use Database\Factories\MotivoReprovacaoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MotivoReprovacao extends Model
{
    /** @use HasFactory<MotivoReprovacaoFactory> */
    use HasFactory;

    protected $table = 'motivos_reprovacao';

    protected $fillable = [
        'codigo',
        'mensagem',
    ];

    protected function casts(): array
    {
        return [
            'despesa_id' => 'integer',
        ];
    }

    public function despesa(): BelongsTo
    {
        return $this->belongsTo(Despesa::class, 'despesa_id');
    }
}
