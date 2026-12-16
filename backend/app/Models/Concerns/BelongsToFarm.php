<?php

namespace App\Models\Concerns;

use App\Models\Farm;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Comportement commun à toutes les données métier rattachées à une exploitation.
 *
 * farm_id n'est jamais "fillable" : il ne doit pas pouvoir être choisi par le
 * client (formulaire ou API), sinon un utilisateur pourrait écrire dans
 * l'exploitation d'un autre.
 */
trait BelongsToFarm
{
    public function farm(): BelongsTo
    {
        return $this->belongsTo(Farm::class);
    }
}
