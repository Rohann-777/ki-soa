<?php

namespace App\Http\Resources;

use App\Models\Expense;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Expense
 */
class ExpenseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'category' => ['value' => $this->category->value, 'label' => $this->category->label()],
            'label' => $this->label,
            'amount' => $this->amount,
            'spent_on' => $this->spent_on->toDateString(),
            // Origine : achat d'intrant, activité ou saisie manuelle.
            'origin' => match (true) {
                $this->stock_movement_id !== null => 'purchase',
                $this->activity_id !== null => 'activity',
                default => 'manual',
            },
            'batch' => $this->whenLoaded('batch', fn () => $this->batch ? ['id' => $this->batch->id, 'code' => $this->batch->code] : null),
            'user' => $this->whenLoaded('user', fn () => ['id' => $this->user->id, 'name' => $this->user->name]),
            'can' => [
                'update' => $request->user()?->can('update', $this->resource) ?? false,
            ],
        ];
    }
}
