<?php

return [
    // Fuso usado para "data do processamento" e exibição.
    'timezone' => env('REIMBURSEMENT_TIMEZONE', 'America/Sao_Paulo'),

    // Somente para desenvolvimento; ignorado em produção.
    'simulate_failure' => (bool) env('REIMBURSEMENT_SIMULATE_FAILURE', false),
];
