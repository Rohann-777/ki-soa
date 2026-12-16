<?php

namespace App\Models;

use App\Enums\ExpenseCategory;
use App\Models\Concerns\BelongsToFarm;
use App\Models\Concerns\InvalidatesFarmStats;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['batch_id', 'category', 'label', 'amount', 'spent_on'])]
class Expense extends Model
{
    use BelongsToFarm, HasFactory, InvalidatesFarmStats;

    protected function casts(): array
    {
        return [
            'category' => ExpenseCategory::class,
            'amount' => 'decimal:2',
            'spent_on' => 'date',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    /** Mouvement d'entrée en stock à l'origine de la dépense (achat d'intrant). */
    public function stockMovement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Activité technique à l'origine de la dépense. */
    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    /**
     * Dépense générée par une autre opération (achat d'intrant, activité) :
     * elle se modifie à la source, pas directement.
     */
    public function isAutomatic(): bool
    {
        return $this->stock_movement_id !== null || $this->activity_id !== null;
    }
}
