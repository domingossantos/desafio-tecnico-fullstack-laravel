<?php

namespace App\Enums;

enum AttemptStatus: string
{
    case Running = 'running';
    case Succeeded = 'succeeded';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Running => 'Em andamento',
            self::Succeeded => 'Concluída',
            self::Failed => 'Falhou',
        };
    }
}
