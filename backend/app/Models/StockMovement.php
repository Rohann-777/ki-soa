<?php

namespace App\Models;

use App\Enums\StockMovementType;
use App\Models\Concerns\BelongsToFarm;
use App\Models\Concerns\InvalidatesFarmStats;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

/**
 * Mouvement de stock : ligne immuable du journal, chaînée et scellée par HMAC.
 *
 * Aucun champ n'est "fillable" : un mouvement est construit uniquement par le
 * service de stock, qui calcule lui-même les soldes et le sceau.
 */
class StockMovement extends Model
{
    use BelongsToFarm, HasFactory, InvalidatesFarmStats;

    /** Valeur de previous_hash pour le premier mouvement d'un intrant. */
    public const GENESIS_HASH = '0000000000000000000000000000000000000000000000000000000000000000';

    /** La table n'a pas de colonne updated_at : une ligne n'est jamais modifiée. */
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        // Immutabilité au niveau de l'application. Une modification faite
        // directement en SQL contourne ces événements : c'est alors le HMAC
        // qui permet de la détecter.
        static::updating(function () {
            throw new LogicException('Un mouvement de stock ne peut pas être modifié : enregistrez un ajustement.');
        });

        static::deleting(function () {
            throw new LogicException('Un mouvement de stock ne peut pas être supprimé : enregistrez un ajustement.');
        });
    }

    protected function casts(): array
    {
        return [
            'type' => StockMovementType::class,
            'quantity' => 'decimal:3',
            'stock_before' => 'decimal:3',
            'stock_after' => 'decimal:3',
            'unit_price' => 'decimal:2',
            'moved_at' => 'datetime',
        ];
    }

    public function input(): BelongsTo
    {
        return $this->belongsTo(Input::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function feedDistribution(): HasOne
    {
        return $this->hasOne(FeedDistribution::class);
    }

    public function expense(): HasOne
    {
        return $this->hasOne(Expense::class);
    }
}
