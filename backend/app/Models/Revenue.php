<?php

namespace App\Models;

use App\Enums\RevenueCategory;
use App\Models\Concerns\BelongsToFarm;
use App\Models\Concerns\InvalidatesFarmStats;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['batch_id', 'category', 'label', 'amount', 'received_on'])]
class Revenue extends Model
{
    use BelongsToFarm, HasFactory, InvalidatesFarmStats;

    protected function casts(): array
    {
        return [
            'category' => RevenueCategory::class,
            'amount' => 'decimal:2',
            'received_on' => 'date',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    /** Vente d'animaux à l'origine de la recette. */
    public function batchOutput(): BelongsTo
    {
        return $this->belongsTo(BatchOutput::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Recette générée par une vente d'animaux : elle se gère depuis la sortie du lot. */
    public function isAutomatic(): bool
    {
        return $this->batch_output_id !== null;
    }
}
