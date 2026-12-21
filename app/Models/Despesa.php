<?php

namespace App\Models;

use App\Enums\ResultadoDespesa;
use Database\Factories\DespesaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Despesa extends Model
{
    /** @use HasFactory<DespesaFactory> */
    use HasFactory;

    protected $table = 'despesas';

    protected $fillable = [
        'categoria_id',
        'descricao',
        'data_despesa',
        'valor_centavos',
        'numero_comprovante',
        'observacoes',
    ];

    protected function casts(): array
    {
        return [
            'solicitacao_reembolso_id' => 'integer',
            'categoria_id' => 'integer',
            'data_despesa' => 'date',
            'valor_centavos' => 'integer',
            'resultado' => ResultadoDespesa::class,
        ];
    }

    public function solicitacaoReembolso(): BelongsTo
    {
        return $this->belongsTo(SolicitacaoReembolso::class, 'solicitacao_reembolso_id');
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(CategoriaDespesa::class, 'categoria_id');
    }

    public function motivosReprovacao(): HasMany
    {
        return $this->hasMany(MotivoReprovacao::class, 'despesa_id');
    }
}
