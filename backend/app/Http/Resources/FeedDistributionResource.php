<?php

namespace App\Http\Resources;

use App\Models\FeedDistribution;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin FeedDistribution
 */
class FeedDistributionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'quantity_kg' => $this->quantity_kg,
            'distributed_at' => $this->distributed_at->toIso8601String(),
            'notes' => $this->notes,
            'batch' => $this->whenLoaded('batch', fn () => ['id' => $this->batch->id, 'code' => $this->batch->code]),
            'input' => $this->whenLoaded('input', fn () => ['id' => $this->input->id, 'name' => $this->input->name]),
            'user' => $this->whenLoaded('user', fn () => ['id' => $this->user->id, 'name' => $this->user->name]),
            'stock_movement' => $this->whenLoaded('stockMovement', fn () => [
                'id' => $this->stockMovement->id,
                'stock_after' => $this->stockMovement->stock_after,
                'hash' => $this->stockMovement->hash,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
