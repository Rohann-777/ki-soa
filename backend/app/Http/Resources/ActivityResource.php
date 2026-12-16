<?php

namespace App\Http\Resources;

use App\Models\Activity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Activity
 */
class ActivityResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => ['value' => $this->type->value, 'label' => $this->type->label()],
            'performed_at' => $this->performed_at->toIso8601String(),
            'description' => $this->description,
            'cost' => $this->cost,
            'batch' => $this->whenLoaded('batch', fn () => [
                'id' => $this->batch->id,
                'code' => $this->batch->code,
                'building' => $this->batch->relationLoaded('building')
                    ? ['id' => $this->batch->building->id, 'code' => $this->batch->building->code]
                    : null,
            ]),
            'user' => $this->whenLoaded('user', fn () => ['id' => $this->user->id, 'name' => $this->user->name]),
            'expense_id' => $this->whenLoaded('expense', fn () => $this->expense?->id),
            'can' => [
                'update' => $request->user()?->can('update', $this->resource) ?? false,
                'delete' => $request->user()?->can('delete', $this->resource) ?? false,
            ],
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
