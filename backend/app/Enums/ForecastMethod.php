<?php

namespace App\Enums;

enum ForecastMethod: string
{
    case History = 'history';
    case Theoretical = 'theoretical';

    public function label(): string
    {
        return match ($this) {
            self::History => 'Historique des distributions (14 jours)',
            self::Theoretical => 'Rations théoriques × effectifs',
        };
    }
}
