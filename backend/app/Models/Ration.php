<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use App\Models\Concerns\InvalidatesFarmStats;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ration prévue (kg par tête et par jour) d'un aliment pour un lot.
 */
#[Fillable(['batch_id', 'input_id', 'kg_per_head_per_day', 'starts_on', 'ends_on'])]
class Ration extends Model
{
    use BelongsToFarm, HasFactory, InvalidatesFarmStats;

    protected function casts(): array
    {
        return [
            'kg_per_head_per_day' => 'decimal:3',
            'starts_on' => 'date',
            'ends_on' => 'date',
        ];
    }

    /** Rations en vigueur à une date donnée. */
    public function scopeInEffectOn(Builder $query, CarbonInterface $date): void
    {
        $query->whereDate('starts_on', '<=', $date)
            ->where(fn (Builder $q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $date));
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    public function input(): BelongsTo
    {
        return $this->belongsTo(Input::class);
    }
}
