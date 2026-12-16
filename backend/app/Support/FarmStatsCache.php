<?php

namespace App\Support;

use Closure;
use Illuminate\Contracts\Cache\Repository;

/**
 * Cache des statistiques d'une exploitation (tableau de bord, finances,
 * résultats des campagnes).
 *
 * Stratégie d'invalidation par version :
 *   clé = farm:{id}:stats:v{version}:{nom}
 * Toute écriture qui modifie les statistiques incrémente la version de
 * l'exploitation : toutes les anciennes clés deviennent introuvables d'un coup
 * et expirent d'elles-mêmes (TTL). Aucune liste de clés à maintenir, et cela
 * fonctionne avec tous les drivers de cache (database, file, redis…).
 *
 * Le TTL (10 min) est un filet de sécurité : même si une invalidation était
 * oubliée, une donnée périmée ne survivrait pas plus de 10 minutes.
 */
final class FarmStatsCache
{
    public const TTL_SECONDS = 600;

    /** Invalidations suspendues (import en masse) : voir muted(). */
    private static bool $muted = false;

    public function __construct(private readonly Repository $cache) {}

    /**
     * Exécute un traitement en masse sans invalider le cache à chaque écriture.
     * L'appelant invalide une seule fois à la fin.
     */
    public static function muted(Closure $callback): mixed
    {
        $previous = self::$muted;
        self::$muted = true;

        try {
            return $callback();
        } finally {
            self::$muted = $previous;
        }
    }

    public static function isMuted(): bool
    {
        return self::$muted;
    }

    /**
     * Le résultat est converti en données JSON (tableaux, chaînes, nombres)
     * avant d'être mis en cache. Laravel 13 refuse de recréer des objets PHP
     * lus dans le cache (cache.serializable_classes = false, protection contre
     * les "gadget chains" si APP_KEY fuitait) : une Collection ou une date
     * Carbon y reviendrait en __PHP_Incomplete_Class. Ces statistiques partent
     * de toute façon en JSON vers l'interface : la conversion ne perd rien.
     */
    public function remember(int $farmId, string $name, Closure $compute): mixed
    {
        return $this->cache->remember(
            "farm:{$farmId}:stats:v{$this->version($farmId)}:{$name}",
            self::TTL_SECONDS,
            fn () => json_decode(json_encode($compute(), JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR),
        );
    }

    public function invalidate(int $farmId): void
    {
        $key = $this->versionKey($farmId);

        $this->cache->add($key, 1);       // crée la version si elle n'existe pas encore
        $this->cache->increment($key);    // incrément atomique
    }

    public function version(int $farmId): int
    {
        return (int) $this->cache->get($this->versionKey($farmId), 1);
    }

    private function versionKey(int $farmId): string
    {
        return "farm:{$farmId}:stats:version";
    }
}
