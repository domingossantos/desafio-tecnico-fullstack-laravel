<?php

namespace App\Enums;

enum RejectionReason: string
{
    case AMOUNT_EXCEEDED = 'amount_exceeded';
    case FUTURE_DATE = 'future_date';
    case DUPLICATE_RECEIPT = 'duplicate_receipt';

    /** Texto do motivo, para a tela de detalhes (RF06). */
    public function description(): string
    {
        return match ($this) {
            self::AMOUNT_EXCEEDED => 'Valor superior a R$ 500,00',
            self::FUTURE_DATE => 'Data posterior à data do processamento',
            self::DUPLICATE_RECEIPT => 'Número de comprovante repetido na solicitação',
        };
    }

    public static function label(): array
    {
        return [
            self::AMOUNT_EXCEEDED,
            self::FUTURE_DATE,
            self::DUPLICATE_RECEIPT
        ];
    }
}
