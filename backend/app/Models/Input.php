<?php

namespace App\Models;

use App\Enums\InputCategory;
use App\Models\Concerns\BelongsToFarm;
use App\Models\Concerns\InvalidatesFarmStats;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Intrant (aliment, médicament…) et son stock disponible.
 *
 * quantity_available n'est pas "fillable" : le stock ne change qu'au travers
 * d'un mouvement de stock enregistré par le service métier, jamais par une
 * simple modification de la fiche.
 */
#[Fillable([
    'name', 'category', 'unit', 'alert_threshold', 'unit_price',
    'package_size', 'lead_time_days', 'is_active',
])]
class Input extends Model
{
    use BelongsToFarm, HasFactory, InvalidatesFarmStats;

    protected function casts(): array
    {
        return [
            'category' => InputCategory::class,
            'quantity_available' => 'decimal:3',
            'alert_threshold' => 'decimal:3',
            'unit_price' => 'decimal:2',
            'package_size' => 'decimal:3',
            'lead_time_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function scopeFeed(Builder $query): void
    {
        $query->where('category', InputCategory::Feed);
    }

    /** Intrants dont le stock a atteint ou franchi le seuil d'alerte. */
    public function scopeCritical(Builder $query): void
    {
        $query->whereColumn('quantity_available', '<=', 'alert_threshold');
    }

    public function isCritical(): bool
    {
        return bccomp($this->quantity_available, $this->alert_threshold, 3) <= 0;
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function feedDistributions(): HasMany
    {
        return $this->hasMany(FeedDistribution::class);
    }

    public function rations(): HasMany
    {
        return $this->hasMany(Ration::class);
    }

    public function forecast(): HasOne
    {
        return $this->hasOne(StockForecast::class);
    }
}
