<?php

namespace App\Enums;

enum StockMovementType: string
{
    case Initial = 'initial';
    case Entry = 'entry';
    case Exit = 'exit';
    case Consumption = 'consumption';
    case Adjustment = 'adjustment';

    public function label(): string
    {
        return match ($this) {
            self::Initial => 'Stock initial',
            self::Entry => 'Entrée',
            self::Exit => 'Sortie',
            self::Consumption => 'Consommation',
            self::Adjustment => 'Ajustement',
        };
    }

    /**
     * Sens attendu de la variation : +1 augmente le stock, -1 le diminue,
     * 0 pour un ajustement qui peut aller dans les deux sens.
     */
    public function direction(): int
    {
        return match ($this) {
            self::Initial, self::Entry => 1,
            self::Exit, self::Consumption => -1,
            self::Adjustment => 0,
        };
    }
}
