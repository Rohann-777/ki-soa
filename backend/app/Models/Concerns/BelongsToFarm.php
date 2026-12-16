<?php

namespace App\Models\Concerns;

use App\Models\Farm;
use App\Models\Scopes\FarmScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;
use LogicException;

/**
 * Comportement commun à toutes les données métier rattachées à une exploitation.
 *
 * farm_id n'est jamais "fillable" : il ne doit pas pouvoir être choisi par le
 * client (formulaire ou API), sinon un utilisateur pourrait écrire dans
 * l'exploitation d'un autre. Il est déduit de l'utilisateur connecté.
 */
trait BelongsToFarm
{
    /** Appelée automatiquement par Eloquent au démarrage du modèle. */
    public static function bootBelongsToFarm(): void
    {
        static::addGlobalScope(new FarmScope);

        static::creating(function (Model $model) {
            $user = Auth::user();

            if ($user === null) {
                return; // console, jobs, seeders : farm_id fourni explicitement
            }

            if ($model->farm_id === null) {
                $model->farm_id = $user->farm_id;
            } elseif ((int) $model->farm_id !== (int) $user->farm_id) {
                // Garde-fou contre une erreur de programmation.
                throw new LogicException("Création refusée : la donnée n'appartient pas à l'exploitation de l'utilisateur.");
            }
        });
    }

    public function farm(): BelongsTo
    {
        return $this->belongsTo(Farm::class);
    }
}
