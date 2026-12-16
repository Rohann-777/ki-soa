<?php

namespace App\Enums;

enum ExpenseCategory: string
{
    case Feed = 'feed';
    case Health = 'health';
    case Labor = 'labor';
    case Energy = 'energy';
    case Transport = 'transport';
    case Maintenance = 'maintenance';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Feed => 'Alimentation',
            self::Health => 'Santé (médicaments, vétérinaire)',
            self::Labor => "Main-d'œuvre",
            self::Energy => 'Énergie',
            self::Transport => 'Transport',
            self::Maintenance => 'Entretien',
            self::Other => 'Autre',
        };
    }
}
