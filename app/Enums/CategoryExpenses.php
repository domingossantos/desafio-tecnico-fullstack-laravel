<?php

namespace App\Enums;

enum CategoryExpenses: string
{
    case TRANSPORT = 'Transporte';
    case FOOD = 'Alimentação';
    case LODGING = 'Hospedagem';
    case MATERIAL = 'Material';
    case EVENTS = 'Eventos';
    case EDUCATION = 'Educação';

    public static function toArray(): array
    {
        return [
            self::TRANSPORT,
            self::FOOD,
            self::LODGING,
            self::MATERIAL,
            self::EVENTS,
            self::EDUCATION
        ];
    }
}
