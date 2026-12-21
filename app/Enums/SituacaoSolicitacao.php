<?php

namespace App\Enums;

enum SituacaoSolicitacao: string
{
    case RASCUNHO = 'rascunho';
    case AGUARDANDO_PROCESSAMENTO = 'aguardando_processamento';
    case PROCESSANDO = 'processando';
    case PROCESSADA = 'processada';
    case FALHA = 'falha';
}
