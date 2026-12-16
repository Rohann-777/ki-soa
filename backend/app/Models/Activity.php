<?php

namespace App\Models;

use App\Enums\ActivityType;
use App\Models\Concerns\BelongsToFarm;
use App\Models\Concerns\InvalidatesFarmStats;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Activité technique réalisée sur un lot (nettoyage, vaccination, pesée…).
 */
#[Fillable(['batch_id', 'user_id', 'type', 'performed_at', 'description', 'cost'])]
class Activity extends Model
{
    use BelongsToFarm, HasFactory, InvalidatesFarmStats;

    protected function casts(): array
    {
        return [
            'type' => ActivityType::class,
            'performed_at' => 'datetime',
            'cost' => 'decimal:2',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Dépense générée par le coût de l'activité. */
    public function expense(): HasOne
    {
        return $this->hasOne(Expense::class);
    }
}
