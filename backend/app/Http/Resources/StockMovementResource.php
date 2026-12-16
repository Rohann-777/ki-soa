<?php

namespace App\Http\Resources;

use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin StockMovement
 */
class StockMovementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'input_id' => $this->input_id,
            'type' => ['value' => $this->type->value, 'label' => $this->type->label()],
            'quantity' => $this->quantity,
            'stock_before' => $this->stock_before,
            'stock_after' => $this->stock_after,
            'unit_price' => $this->unit_price,
            'reason' => $this->reason,
            'moved_at' => $this->moved_at->toIso8601String(),
            'batch' => $this->whenLoaded('batch', fn () => $this->batch ? ['id' => $this->batch->id, 'code' => $this->batch->code] : null),
            'user' => $this->whenLoaded('user', fn () => ['id' => $this->user->id, 'name' => $this->user->name]),
            // Visible dans l'interface : preuve du chaînage cryptographique.
            'seal' => [
                'previous_hash' => $this->previous_hash,
                'hash' => $this->hash,
            ],
        ];
    }
}
