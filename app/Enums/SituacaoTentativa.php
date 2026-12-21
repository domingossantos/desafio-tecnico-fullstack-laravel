<?php

namespace App\Enums;

enum SituacaoTentativa: string
{
    case EM_ANDAMENTO = 'em_andamento';
    case SUCESSO = 'sucesso';
    case FALHA = 'falha';
    case INTERROMPIDA = 'interrompida';
}
