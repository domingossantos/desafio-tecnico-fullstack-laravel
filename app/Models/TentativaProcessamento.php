<?php

namespace App\Models;

use App\Enums\SituacaoTentativa;
use Database\Factories\TentativaProcessamentoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TentativaProcessamento extends Model
{
    /** @use HasFactory<TentativaProcessamentoFactory> */
    use HasFactory;

    protected $table = 'tentativas_processamento';

    protected $fillable = [
        'ciclo',
        'numero_tentativa',
        'situacao',
        'data_referencia',
        'iniciada_em',
        'finalizada_em',
        'erro',
    ];

    protected $attributes = [
        'situacao' => SituacaoTentativa::EM_ANDAMENTO->value,
    ];

    protected function casts(): array
    {
        return [
            'solicitacao_reembolso_id' => 'integer',
            'ciclo' => 'integer',
            'numero_tentativa' => 'integer',
            'situacao' => SituacaoTentativa::class,
            'data_referencia' => 'date',
            'iniciada_em' => 'datetime',
            'finalizada_em' => 'datetime',
        ];
    }

    public function solicitacaoReembolso(): BelongsTo
    {
        return $this->belongsTo(SolicitacaoReembolso::class, 'solicitacao_reembolso_id');
    }
}
