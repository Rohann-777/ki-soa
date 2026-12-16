<?php

namespace App\Http\Resources;

use App\Models\Input;
use App\Support\Decimal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Input
 */
class InputResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'category' => ['value' => $this->category->value, 'label' => $this->category->label()],
            'unit' => $this->unit,
            'quantity_available' => $this->quantity_available,
            'alert_threshold' => $this->alert_threshold,
            'is_critical' => $this->isCritical(),
            'unit_price' => $this->unit_price,
            'stock_value' => Decimal::normalize(bcmul($this->quantity_available, $this->unit_price, 5), 2),
            'package_size' => $this->package_size,
            'lead_time_days' => $this->lead_time_days,
            'is_active' => $this->is_active,
            'can' => [
                'update' => $request->user()?->can('update', $this->resource) ?? false,
                'delete' => $request->user()?->can('delete', $this->resource) ?? false,
                'record_movement' => $request->user()?->can('recordMovement', $this->resource) ?? false,
            ],
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
