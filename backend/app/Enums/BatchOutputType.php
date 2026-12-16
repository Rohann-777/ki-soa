<?php

namespace App\Enums;

enum BatchOutputType: string
{
    case Sale = 'sale';
    case Mortality = 'mortality';
    case Culling = 'culling';

    public function label(): string
    {
        return match ($this) {
            self::Sale => 'Vente',
            self::Mortality => 'Mortalité',
            self::Culling => 'Réforme',
        };
    }
}
