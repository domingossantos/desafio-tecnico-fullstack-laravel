<?php

namespace App\Enums;

enum ExpenseCategory: string
{
    case Food = 'food';
    case Transport = 'transport';
    case Lodging = 'lodging';
    case Fuel = 'fuel';
    case OfficeSupplies = 'office_supplies';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Food => 'Alimentação',
            self::Transport => 'Transporte',
            self::Lodging => 'Hospedagem',
            self::Fuel => 'Combustível',
            self::OfficeSupplies => 'Material de escritório',
            self::Other => 'Outros',
        };
    }
}
