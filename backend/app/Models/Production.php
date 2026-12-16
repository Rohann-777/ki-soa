<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Type de production suivi par un lot (porc charcutier, porcelet sevré…).
 */
#[Fillable(['name', 'unit', 'description'])]
class Production extends Model
{
    use BelongsToFarm, HasFactory;

    public function batches(): HasMany
    {
        return $this->hasMany(Batch::class);
    }
}
