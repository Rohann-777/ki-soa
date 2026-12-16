<?php

namespace App\Enums;

enum FarmType: string
{
    case Farrow = 'farrow';
    case Finish = 'finish';
    case FarrowToFinish = 'farrow_to_finish';

    public function label(): string
    {
        return match ($this) {
            self::Farrow => 'Naisseur',
            self::Finish => 'Engraisseur',
            self::FarrowToFinish => 'Naisseur-engraisseur',
        };
    }
}
