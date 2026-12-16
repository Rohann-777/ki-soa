<?php

namespace App\Http\Resources;

use App\Models\BatchOutput;
use App\Support\Decimal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin BatchOutput
 */
class BatchOutputResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'batch_id' => $this->batch_id,
            'type' => ['value' => $this->type->value, 'label' => $this->type->label()],
            'head_count' => $this->head_count,
            'total_weight_kg' => $this->total_weight_kg,
            'avg_weight_kg' => $this->total_weight_kg
                ? Decimal::normalize(bcdiv($this->total_weight_kg, (string) $this->head_count, 4), 1)
                : null,
            'occurred_on' => $this->occurred_on->toDateString(),
            'notes' => $this->notes,
            'user' => $this->whenLoaded('user', fn () => ['id' => $this->user->id, 'name' => $this->user->name]),
            'revenue' => $this->whenLoaded('revenue', fn () => $this->revenue
                ? ['id' => $this->revenue->id, 'amount' => $this->revenue->amount]
                : null),
        ];
    }
}
