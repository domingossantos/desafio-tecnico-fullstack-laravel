<?php

namespace Database\Seeders;

use App\Repositories\CategoriaDespesaRepository;
use Illuminate\Database\Seeder;

class CategoriaDespesaSeeder extends Seeder
{
    public function run(CategoriaDespesaRepository $categoriaRepository): void
    {
        $categoriaRepository->garantirCategoriasIniciais();
    }
}
