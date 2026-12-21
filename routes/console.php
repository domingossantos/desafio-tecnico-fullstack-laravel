<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Métricas do painel Horizon (tempo médio e vazão): um retrato da fila a cada 5 minutos.
Schedule::command('horizon:snapshot')->everyFiveMinutes();
