<?php

namespace App\Models;

use App\Enums\EtapaSolicitacao;
use App\Enums\SituacaoSolicitacao;
use Database\Factories\SolicitacaoReembolsoFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SolicitacaoReembolso extends Model
{
    /** @use HasFactory<SolicitacaoReembolsoFactory> */
    use HasFactory, HasUlids;

    protected $table = 'solicitacoes_reembolso';

    protected $fillable = [
        'nome_solicitante',
        'cpf',
        'email',
        'departamento',
        'justificativa',
    ];

    protected $attributes = [
        'situacao' => SituacaoSolicitacao::RASCUNHO->value,
        'etapa_atual' => EtapaSolicitacao::IDENTIFICACAO->value,
        'ciclo_processamento' => 0,
        'total_solicitado_centavos' => 0,
    ];

    public function uniqueIds(): array
    {
        return ['protocolo'];
    }

    protected function casts(): array
    {
        return [
            'usuario_id' => 'integer',
            'situacao' => SituacaoSolicitacao::class,
            'etapa_atual' => EtapaSolicitacao::class,
            'ciclo_processamento' => 'integer',
            'total_solicitado_centavos' => 'integer',
            'total_aprovado_centavos' => 'integer',
            'total_reprovado_centavos' => 'integer',
            'quantidade_aprovada' => 'integer',
            'quantidade_reprovada' => 'integer',
            'enviada_em' => 'datetime',
            'concluida_em' => 'datetime',
        ];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function despesas(): HasMany
    {
        return $this->hasMany(Despesa::class, 'solicitacao_reembolso_id');
    }

    public function tentativasProcessamento(): HasMany
    {
        return $this->hasMany(TentativaProcessamento::class, 'solicitacao_reembolso_id');
    }
}
