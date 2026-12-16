<?php

namespace App\Models\Concerns;

use App\Support\FarmStatsCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Toute écriture sur ce modèle invalide les statistiques en cache de son
 * exploitation.
 *
 * DB::afterCommit : l'invalidation a lieu APRÈS la validation de la
 * transaction. Si elle avait lieu avant, une autre requête pourrait relire
 * les anciennes données (pas encore validées) et les remettre en cache.
 * En cas de rollback, rien n'a changé : aucune invalidation n'est nécessaire.
 */
trait InvalidatesFarmStats
{
    public static function bootInvalidatesFarmStats(): void
    {
        $invalidate = function (Model $model) {
            if (FarmStatsCache::isMuted()) {
                return;   // import en masse : une seule invalidation à la fin
            }

            $farmId = (int) $model->farm_id;
            DB::afterCommit(fn () => app(FarmStatsCache::class)->invalidate($farmId));
        };

        static::saved($invalidate);
        static::deleted($invalidate);
    }
}
