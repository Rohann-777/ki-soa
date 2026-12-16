<?php

namespace App\Events;

use App\Models\StockMovement;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Un mouvement de stock vient d'être enregistré.
 *
 * ShouldDispatchAfterCommit : l'événement n'est diffusé qu'après la validation
 * de la transaction. Si la distribution est annulée (rollback), les listeners
 * ne sont jamais appelés.
 */
class StockMovementRecorded implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public StockMovement $movement) {}
}
