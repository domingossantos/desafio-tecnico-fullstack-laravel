<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Simulação de falha técnica
    |--------------------------------------------------------------------------
    |
    | Quando habilitada, o processamento assíncrono lança uma falha técnica
    | proposital para demonstrar o fluxo de tentativas, falha definitiva e
    | reprocessamento manual (RF07). A flag só é honrada fora de produção
    | (ProcessRequest ignora a simulação quando app()->isProduction()).
    |
    */

    'simulate_failure' => (bool) env('REIMBURSEMENT_SIMULATE_FAILURE', false),

    /*
    |--------------------------------------------------------------------------
    | Tentativas e espera do Job de processamento
    |--------------------------------------------------------------------------
    |
    | Quantidade máxima de tentativas automáticas e lista de espera (em
    | segundos) entre as tentativas. Os testes podem sobrescrever esses
    | valores via config() antes do dispatch.
    |
    */

    'job_tries' => 3,

    'job_backoff' => [5, 15],

];
