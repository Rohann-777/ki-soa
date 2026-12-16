<?php

namespace App\Http\Resources;

use App\Models\Ration;
use App\Support\Decimal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Ration
 */
class RationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $today = today();
        $inEffect = $this->starts_on->lte($today) && ($this->ends_on === null || $this->ends_on->gte($today));

        return [
            'id' => $this->id,
            'batch_id' => $this->batch_id,
            'input' => $this->whenLoaded('input', fn () => ['id' => $this->input->id, 'name' => $this->input->name]),
            'kg_per_head_per_day' => $this->kg_per_head_per_day,
            'starts_on' => $this->starts_on->toDateString(),
            'ends_on' => $this->ends_on?->toDateString(),
            'in_effect' => $inEffect,
            // Besoin du jour pour tout le lot = ration × effectif actuel.
            'daily_need_kg' => $this->whenLoaded('batch', fn () => $inEffect
                ? Decimal::normalize(bcmul($this->kg_per_head_per_day, (string) $this->batch->current_headcount, 3))
                : '0.000'),
        ];
    }
}
