<?php

namespace App\Enums;

enum ReimbursementStatus: string
{
    case Draft = 'draft';
    case Pending = 'pending';
    case Processing = 'processing';
    case Processed = 'processed';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Rascunho',
            self::Pending => 'Aguardando processamento',
            self::Processing => 'Processando',
            self::Processed => 'Processada',
            self::Failed => 'Falha',
        };
    }

    public function inProgress(): bool
    {
        return $this === self::Pending || $this === self::Processing;
    }
}
