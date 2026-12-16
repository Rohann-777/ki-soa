<?php

namespace App\Enums;

enum BuildingType: string
{
    case Farrowing = 'farrowing';
    case Nursery = 'nursery';
    case Finishing = 'finishing';
    case Gestation = 'gestation';
    case Quarantine = 'quarantine';

    public function label(): string
    {
        return match ($this) {
            self::Farrowing => 'Maternité',
            self::Nursery => 'Post-sevrage',
            self::Finishing => 'Engraissement',
            self::Gestation => 'Gestante / verraterie',
            self::Quarantine => 'Quarantaine',
        };
    }
}
