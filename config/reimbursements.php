<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Simulação de falha no processamento
    |--------------------------------------------------------------------------
    |
    | Com true, o job de processamento lança uma exceção em toda tentativa,
    | para demonstrar as novas tentativas, o status "Falha" e o reprocessamento.
    | Só tem efeito com APP_ENV=local; em qualquer outro ambiente é ignorada.
    |
    */

    'simulate_failure' => (bool) env('REIMBURSEMENT_SIMULATE_FAILURE', false),

];
