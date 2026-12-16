<?php

namespace App\Services\Stock;

use App\Models\StockMovement;
use App\Support\Decimal;
use RuntimeException;

/**
 * Cryptographie du journal de stock : calcule et vérifie le sceau HMAC-SHA256
 * de chaque mouvement.
 *
 *   hash = HMAC-SHA256( LEDGER_KEY, représentation canonique du mouvement )
 *
 * La représentation canonique inclut previous_hash : chaque sceau dépend donc
 * de tous les mouvements précédents de l'intrant (chaînage).
 */
final class LedgerSigner
{
    private function __construct(private readonly string $key) {}

    /**
     * Construit le signataire à partir de la clé de configuration
     * (format "base64:…" produit par php artisan ledger:key).
     */
    public static function fromKey(?string $configuredKey): self
    {
        if (blank($configuredKey)) {
            throw new RuntimeException('Clé du journal de stock absente : lancez « php artisan ledger:key ».');
        }

        $key = str_starts_with($configuredKey, 'base64:')
            ? base64_decode(substr($configuredKey, 7), true)
            : $configuredKey;

        if ($key === false || strlen($key) < 32) {
            throw new RuntimeException('La clé du journal de stock doit faire au moins 32 octets.');
        }

        return new self($key);
    }

    public function seal(StockMovement $movement): string
    {
        return hash_hmac('sha256', $this->canonicalize($movement), $this->key);
    }

    /**
     * Comparaison en temps constant (hash_equals) : la durée de la comparaison
     * ne révèle pas combien de caractères du sceau sont corrects.
     */
    public function isAuthentic(StockMovement $movement): bool
    {
        return hash_equals($this->seal($movement), (string) $movement->hash);
    }

    /**
     * Représentation unique et sans ambiguïté du mouvement.
     *
     * JSON plutôt qu'une simple concaténation "a|b|c" : avec une concaténation,
     * un motif contenant "|" pourrait produire la même chaîne pour deux
     * mouvements différents. Les décimaux sont normalisés ("12.500") pour que
     * le sceau calculé à la création soit identique à celui recalculé depuis
     * la base de données.
     */
    public function canonicalize(StockMovement $movement): string
    {
        return json_encode([
            'previous_hash' => $movement->previous_hash,
            'farm_id' => (int) $movement->farm_id,
            'input_id' => (int) $movement->input_id,
            'batch_id' => $movement->batch_id === null ? null : (int) $movement->batch_id,
            'user_id' => (int) $movement->user_id,
            'type' => $movement->type->value,
            'quantity' => Decimal::normalize($movement->quantity),
            'stock_before' => Decimal::normalize($movement->stock_before),
            'stock_after' => Decimal::normalize($movement->stock_after),
            'unit_price' => Decimal::normalize($movement->unit_price, 2),
            'reason' => $movement->reason,
            'moved_at' => $movement->moved_at->format('Y-m-d H:i:s'),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
