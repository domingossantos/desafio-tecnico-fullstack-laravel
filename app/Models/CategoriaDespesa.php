<?php

namespace App\Models;

use Database\Factories\CategoriaDespesaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CategoriaDespesa extends Model
{
    /** @use HasFactory<CategoriaDespesaFactory> */
    use HasFactory;

    protected $table = 'categorias_despesa';

    protected $fillable = [
        'nome',
    ];

    public function despesas(): HasMany
    {
        return $this->hasMany(Despesa::class, 'categoria_id');
    }
}
