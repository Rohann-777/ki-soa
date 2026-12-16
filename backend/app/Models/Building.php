<?php

namespace App\Models;

use App\Enums\BuildingState;
use App\Enums\BuildingType;
use App\Models\Concerns\BelongsToFarm;
use App\Models\Concerns\InvalidatesFarmStats;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Unité de production : bâtiment ou salle d'élevage.
 */
#[Fillable(['code', 'name', 'type', 'capacity', 'location', 'state', 'commissioned_on'])]
class Building extends Model
{
    use BelongsToFarm, HasFactory, InvalidatesFarmStats;

    protected function casts(): array
    {
        return [
            'type' => BuildingType::class,
            'state' => BuildingState::class,
            'capacity' => 'integer',
            'commissioned_on' => 'date',
        ];
    }

    public function batches(): HasMany
    {
        return $this->hasMany(Batch::class);
    }
}
