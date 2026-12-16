<?php

namespace App\Http\Resources;

use App\Models\Revenue;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Revenue
 */
class RevenueResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'category' => ['value' => $this->category->value, 'label' => $this->category->label()],
            'label' => $this->label,
            'amount' => $this->amount,
            'received_on' => $this->received_on->toDateString(),
            'origin' => $this->batch_output_id !== null ? 'sale' : 'manual',
            'batch' => $this->whenLoaded('batch', fn () => $this->batch ? ['id' => $this->batch->id, 'code' => $this->batch->code] : null),
            'user' => $this->whenLoaded('user', fn () => ['id' => $this->user->id, 'name' => $this->user->name]),
            'can' => [
                'update' => $request->user()?->can('update', $this->resource) ?? false,
            ],
        ];
    }
}
