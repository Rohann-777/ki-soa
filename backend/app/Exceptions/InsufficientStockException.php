<?php

namespace App\Exceptions;

use App\Models\Input;
use App\Support\Decimal;
use Illuminate\Support\Facades\Log;

/**
 * Contrainte métier de l'affectation : une opération ne peut pas rendre
 * le stock négatif.
 */
class InsufficientStockException extends BusinessRuleException
{
    public function __construct(
        public readonly Input $input,
        public readonly string $available,
        public readonly string $requested,
    ) {
        parent::__construct(sprintf(
            'Stock insuffisant pour « %s » : %s %s disponible(s), %s %s demandé(s).',
            $input->name,
            Decimal::format($available), $input->unit,
            Decimal::format($requested), $input->unit,
        ));

        $this->context = [
            'input_id' => $input->id,
            'available' => $available,
            'requested' => $requested,
            'unit' => $input->unit,
        ];
    }

    public function report(): bool
    {
        Log::info('Opération refusée : stock insuffisant', $this->context);

        return true;
    }
}
