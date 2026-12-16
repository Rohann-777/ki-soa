<?php

namespace App\Events;

use App\Models\Input;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Le stock d'un intrant vient de franchir son seuil d'alerte à la baisse
 * (il était au-dessus avant le mouvement, il est au seuil ou en dessous après).
 *
 * Déclenché au franchissement seulement, pas à chaque mouvement sous le seuil :
 * le responsable reçoit une alerte, pas une alerte par distribution.
 */
class StockCritical implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Input $input,
        public string $quantity,
    ) {}
}
