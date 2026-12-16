<?php

namespace App\Models;

use App\Enums\BatchOutputType;
use App\Models\Concerns\BelongsToFarm;
use App\Models\Concerns\InvalidatesFarmStats;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Sortie d'animaux d'un lot : vente, mortalité ou réforme (résultat de production).
 */
#[Fillable(['batch_id', 'type', 'head_count', 'total_weight_kg', 'occurred_on', 'notes'])]
class BatchOutput extends Model
{
    use BelongsToFarm, HasFactory, InvalidatesFarmStats;

    protected function casts(): array
    {
        return [
            'type' => BatchOutputType::class,
            'head_count' => 'integer',
            'total_weight_kg' => 'decimal:3',
            'occurred_on' => 'date',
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

    public function revenue(): HasOne
    {
        return $this->hasOne(Revenue::class);
    }
}
