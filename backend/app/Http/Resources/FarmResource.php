<?php

namespace App\Http\Resources;

use App\Models\Farm;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Farm
 */
class FarmResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'location' => $this->location,
            'type' => ['value' => $this->type->value, 'label' => $this->type->label()],
            'capacity' => $this->capacity,
            'status' => ['value' => $this->status->value, 'label' => $this->status->label()],
            'target_coverage_days' => $this->target_coverage_days,
            'manager' => $this->whenLoaded('manager', fn () => $this->manager
                ? ['id' => $this->manager->id, 'name' => $this->manager->name]
                : null),
            'users_count' => $this->whenCounted('users'),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
