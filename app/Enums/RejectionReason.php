<?php

namespace App\Enums;

enum RejectionReason: string
{
    case AmountAboveLimit = 'amount_above_limit';
    case DateAfterProcessing = 'date_after_processing';
    case DuplicateReceipt = 'duplicate_receipt';

    public function label(): string
    {
        return match ($this) {
            self::AmountAboveLimit => 'Valor acima de R$ 500,00',
            self::DateAfterProcessing => 'Data posterior à data do processamento',
            self::DuplicateReceipt => 'Comprovante repetido na solicitação',
        };
    }
}
