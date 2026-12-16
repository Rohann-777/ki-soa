<?php

namespace App\Http\Resources;

use App\Models\StockForecast;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin StockForecast
 */
class StockForecastResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'input' => $this->whenLoaded('input', fn () => [
                'id' => $this->input->id,
                'name' => $this->input->name,
                'unit' => $this->input->unit,
                'quantity_available' => $this->input->quantity_available,
                'lead_time_days' => $this->input->lead_time_days,
            ]),
            'status' => $this->status(),   // StockForecast::status()
            'method' => ['value' => $this->method->value, 'label' => $this->method->label()],
            'avg_daily_consumption' => $this->avg_daily_consumption,
            'days_remaining' => $this->days_remaining,
            'stockout_on' => $this->stockout_on?->toDateString(),
            'order_deadline_on' => $this->order_deadline_on?->toDateString(),
            'suggested_order_quantity' => $this->suggested_order_quantity,
            'computed_at' => $this->computed_at->toIso8601String(),
        ];
    }
}
