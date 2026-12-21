<?php

namespace App\Enums;

enum CodigoMotivoReprovacao: string
{
    case VALOR_ACIMA_LIMITE = 'valor_acima_limite';
    case DATA_FUTURA = 'data_futura';
    case COMPROVANTE_DUPLICADO = 'comprovante_duplicado';

    public function mensagem(): string
    {
        return match ($this) {
            self::VALOR_ACIMA_LIMITE => 'Valor superior ao limite de R$ 500,00.',
            self::DATA_FUTURA => 'Data da despesa posterior à data do processamento.',
            self::COMPROVANTE_DUPLICADO => 'Número do comprovante repetido nesta solicitação.',
        };
    }
}
