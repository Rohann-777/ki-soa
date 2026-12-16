<?php

namespace App\Enums;

enum FarmStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Suspended => 'Suspendue',
            self::Archived => 'Archivée',
        };
    }
}
