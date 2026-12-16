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
    /** En deçà de ce nombre de jours avant la date limite, il faut commander bientôt. */
    public const ORDER_SOON_DAYS = 3;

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
            'status' => $this->status(),
            'method' => ['value' => $this->method->value, 'label' => $this->method->label()],
            'avg_daily_consumption' => $this->avg_daily_consumption,
            'days_remaining' => $this->days_remaining,
            'stockout_on' => $this->stockout_on?->toDateString(),
            'order_deadline_on' => $this->order_deadline_on?->toDateString(),
            'suggested_order_quantity' => $this->suggested_order_quantity,
            'computed_at' => $this->computed_at->toIso8601String(),
        ];
    }

    /**
     * no_consumption : aucune consommation prévue ;
     * order_now      : la date limite de commande est atteinte ou dépassée ;
     * order_soon     : elle arrive dans les 3 jours ;
     * ok             : rien à faire pour l'instant.
     */
    private function status(): string
    {
        if ($this->order_deadline_on === null) {
            return 'no_consumption';
        }

        if ($this->order_deadline_on->lte(today())) {
            return 'order_now';
        }

        return $this->order_deadline_on->lte(today()->addDays(self::ORDER_SOON_DAYS)) ? 'order_soon' : 'ok';
    }
}
