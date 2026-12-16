<?php

namespace App\Enums;

enum BuildingState: string
{
    case Operational = 'operational';
    case Maintenance = 'maintenance';
    case OutOfService = 'out_of_service';

    public function label(): string
    {
        return match ($this) {
            self::Operational => 'En service',
            self::Maintenance => 'En maintenance',
            self::OutOfService => 'Hors service',
        };
    }
}
