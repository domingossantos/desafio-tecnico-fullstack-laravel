<?php

namespace App\Enums;

enum EtapaSolicitacao: int
{
    case IDENTIFICACAO = 1;
    case DESPESAS = 2;
    case REVISAO = 3;
}
