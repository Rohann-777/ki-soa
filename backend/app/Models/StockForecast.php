<?php

namespace App\Models;

use App\Enums\ForecastMethod;
use App\Models\Concerns\BelongsToFarm;
use App\Models\Concerns\InvalidatesFarmStats;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Prévision de rupture d'un intrant (module personnel).
 * Donnée calculée : uniquement écrite par le service de prévision.
 */
#[Fillable([
    'avg_daily_consumption', 'method', 'days_remaining', 'stockout_on',
    'order_deadline_on', 'suggested_order_quantity', 'computed_at',
])]
class StockForecast extends Model
{
    use BelongsToFarm, HasFactory, InvalidatesFarmStats;

    /** En deçà de ce nombre de jours avant la date limite, il faut commander bientôt. */
    public const ORDER_SOON_DAYS = 3;

    protected function casts(): array
    {
        return [
            'method' => ForecastMethod::class,
            'avg_daily_consumption' => 'decimal:3',
            'days_remaining' => 'decimal:1',
            'stockout_on' => 'date',
            'order_deadline_on' => 'date',
            'suggested_order_quantity' => 'decimal:3',
            'computed_at' => 'datetime',
        ];
    }

    public function input(): BelongsTo
    {
        return $this->belongsTo(Input::class);
    }

    /**
     * no_consumption : aucune consommation prévue ;
     * order_now      : la date limite de commande est atteinte ou dépassée ;
     * order_soon     : elle arrive dans les 3 jours ;
     * ok             : rien à faire pour l'instant.
     */
    public function status(): string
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
