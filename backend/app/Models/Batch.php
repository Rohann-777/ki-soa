<?php

namespace App\Models;

use App\Enums\BatchStatus;
use App\Models\Concerns\BelongsToFarm;
use App\Models\Concerns\InvalidatesFarmStats;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Lot (bande) d'animaux : la "campagne" de l'élevage porcin.
 *
 * current_headcount n'est pas "fillable" : il découle des sorties enregistrées
 * (ventes, mortalités, réformes) et n'est modifié que par la logique métier.
 */
#[Fillable([
    'building_id', 'production_id', 'code', 'started_on', 'expected_end_on',
    'ended_on', 'status', 'initial_headcount', 'initial_avg_weight_kg', 'notes',
])]
class Batch extends Model
{
    use BelongsToFarm, HasFactory, InvalidatesFarmStats;

    protected static function booted(): void
    {
        // À la création, l'effectif courant est l'effectif initial.
        static::creating(function (Batch $batch) {
            $batch->current_headcount ??= $batch->initial_headcount;
        });
    }

    protected function casts(): array
    {
        return [
            'status' => BatchStatus::class,
            'started_on' => 'date',
            'expected_end_on' => 'date',
            'ended_on' => 'date',
            'initial_headcount' => 'integer',
            'current_headcount' => 'integer',
            'initial_avg_weight_kg' => 'decimal:2',
        ];
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('status', BatchStatus::Active);
    }

    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    public function production(): BelongsTo
    {
        return $this->belongsTo(Production::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    public function feedDistributions(): HasMany
    {
        return $this->hasMany(FeedDistribution::class);
    }

    public function rations(): HasMany
    {
        return $this->hasMany(Ration::class);
    }

    public function outputs(): HasMany
    {
        return $this->hasMany(BatchOutput::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function revenues(): HasMany
    {
        return $this->hasMany(Revenue::class);
    }
}
