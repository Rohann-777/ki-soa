<?php

namespace App\Http\Resources;

use App\Models\Batch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Batch
 */
class BatchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $end = $this->ended_on ?? today();

        return [
            'id' => $this->id,
            'code' => $this->code,
            'status' => ['value' => $this->status->value, 'label' => $this->status->label()],
            'building' => $this->whenLoaded('building', fn () => [
                'id' => $this->building->id, 'code' => $this->building->code, 'name' => $this->building->name,
            ]),
            'production' => $this->whenLoaded('production', fn () => [
                'id' => $this->production->id, 'name' => $this->production->name, 'unit' => $this->production->unit,
            ]),
            'started_on' => $this->started_on->toDateString(),
            'expected_end_on' => $this->expected_end_on->toDateString(),
            'ended_on' => $this->ended_on?->toDateString(),
            'duration_days' => $this->started_on->isFuture() ? 0 : (int) $this->started_on->diffInDays($end),
            'initial_headcount' => $this->initial_headcount,
            'current_headcount' => $this->current_headcount,
            'initial_avg_weight_kg' => $this->initial_avg_weight_kg,
            'notes' => $this->notes,
            'can' => [
                'update' => $request->user()?->can('update', $this->resource) ?? false,
                'change_status' => $request->user()?->can('changeStatus', $this->resource) ?? false,
            ],
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
