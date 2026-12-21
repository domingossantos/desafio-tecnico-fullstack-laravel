<?php

namespace App\Enums;

enum AttemptStatus: string
{
    case Started = 'started';
    case Succeeded = 'succeeded';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Started => 'Em execução',
            self::Succeeded => 'Sucesso',
            self::Failed => 'Falha',
        };
    }
}
