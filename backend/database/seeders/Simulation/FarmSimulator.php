<?php

namespace Database\Seeders\Simulation;

use App\Enums\BatchStatus;
use App\Enums\ExpenseCategory;
use App\Enums\RevenueCategory;
use App\Models\Batch;
use App\Models\Expense;
use App\Models\Farm;
use App\Models\Input;
use App\Models\Ration;
use App\Models\Revenue;
use App\Models\User;
use App\Services\Batches\ActivityService;
use App\Services\Batches\BatchOutputService;
use App\Services\Batches\BatchService;
use App\Services\Feeding\FeedDistributionService;
use App\Services\Forecast\StockForecastService;
use App\Services\Stock\StockService;
use App\Support\FarmStatsCache;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Rejoue jour par jour l'historique d'une exploitation porcine.
 *
 * L'horloge est déplacée (Carbon::setTestNow) puis chaque opération passe par
 * les VRAIS services de l'application : verrous, transactions, journal de
 * stock chaîné et scellé, dépenses générées, alertes, prévisions. Le jeu de
 * démonstration respecte donc exactement les mêmes règles que l'application.
 *
 * Les tirages aléatoires utilisent une graine fixe : le scénario est
 * reproductible d'une exécution à l'autre.
 */
final class FarmSimulator
{
    private const BAG_KG = 50;

    /** @var array<string, Batch> */
    private array $batches = [];

    /** @var array<string, array<string, Ration>> code du lot => créneau => ration en cours */
    private array $rations = [];

    /** @var array<int, string> input_id => clé de l'aliment */
    private array $feedKeys = [];

    private int $turn = 0;

    private Carbon $day;

    /**
     * @param  list<User>  $technicians
     * @param  array<string, Input>  $feeds  aliments (clé => intrant)
     * @param  array<string, Input>  $supplies  autres intrants : vaccin, ivermectine, chaux
     */
    public function __construct(
        private readonly Farm $farm,
        private readonly User $manager,
        private readonly array $technicians,
        private readonly array $feeds,
        private readonly array $supplies,
        private readonly array $options,
    ) {
        foreach ($feeds as $key => $input) {
            $this->feedKeys[$input->id] = $key;
        }
        mt_srand($options['seed']);
    }

    /**
     * @param  list<array>  $plans  plans de lots (voir les seeders d'exploitation)
     */
    public function run(Carbon $start, int $days, array $plans): void
    {
        // Import en masse : une seule transaction (un seul COMMIT au lieu de
        // milliers) et cache invalidé une seule fois, à la fin.
        FarmStatsCache::muted(fn () => DB::transaction(fn () => $this->simulate($start, $days, $plans)));

        Carbon::setTestNow();

        // Prévisions calculées à la date réelle d'aujourd'hui.
        foreach ($this->feeds as $input) {
            app(StockForecastService::class)->compute($input->fresh()->load('farm'));
        }

        app(FarmStatsCache::class)->invalidate($this->farm->id);
    }

    private function simulate(Carbon $start, int $days, array $plans): void
    {
        for ($d = 0; $d <= $days; $d++) {
            $this->day = $start->copy()->addDays($d);

            $this->at(6);
            $this->createAndStartBatches($plans, $d);
            $this->updateRations($plans, $d);

            $this->feedBatches($d);

            $this->at(9);
            $this->recordActivities($plans, $d);

            $this->at(10);
            $this->recordOutputs($plans, $d);

            $this->at(16);
            $this->completeBatches($plans, $d);

            $this->at(17);
            $this->monthlyBookkeeping();

            if (isset($this->options['events'][$d])) {
                ($this->options['events'][$d])($this);
            }
        }
    }

    // --- Accès utilisés par les événements de scénario -------------------------

    public function adjustStock(string $feedKey, int|float $counted, string $reason): void
    {
        $input = $this->feeds[$feedKey]->fresh();

        if ((float) $input->quantity_available > $counted) {
            app(StockService::class)->adjust($input, $counted, $this->manager, $reason);
        }
    }

    // --- Étapes de la journée --------------------------------------------------

    private function createAndStartBatches(array $plans, int $d): void
    {
        foreach ($plans as $plan) {
            if (($plan['created'] ?? $plan['start'] - 3) === $d || ($d === 0 && $plan['start'] <= 0)) {
                $this->batches[$plan['code']] = app(BatchService::class)->create([
                    'building_id' => $plan['building']->id,
                    'production_id' => $plan['production']->id,
                    'code' => $plan['code'],
                    'started_on' => $this->day->copy()->addDays($plan['start'] - $d)->toDateString(),
                    'expected_end_on' => $this->day->copy()->addDays($plan['start'] - $d + ($plan['expected_days'] ?? 150))->toDateString(),
                    'initial_headcount' => $plan['heads'],
                    'initial_avg_weight_kg' => $plan['weight'],
                    'notes' => $plan['notes'] ?? null,
                ], $this->manager);
            }

            if ($plan['start'] === $d) {
                $batch = app(BatchService::class)->start($this->batches[$plan['code']]);
                $this->batches[$plan['code']] = $batch;

                if (isset($plan['purchase_price'])) {
                    $this->expense(ExpenseCategory::Other, sprintf(
                        'Achat de %d porcelets (%s kg) — %s', $plan['heads'], number_format($plan['weight'], 1, ',', ' '), $plan['supplier'],
                    ), $plan['heads'] * $plan['purchase_price'], $batch);
                }
            }
        }
    }

    /** Pose les rations du jour (début de lot, changement de stade). */
    private function updateRations(array $plans, int $d): void
    {
        foreach ($plans as $plan) {
            $batch = $this->batches[$plan['code']] ?? null;

            if (! $batch || $batch->status !== BatchStatus::Active) {
                continue;
            }

            foreach ($plan['rations'] as $r) {
                if ($d - $plan['start'] !== $r['from']) {
                    continue;
                }

                if ($previous = $this->rations[$plan['code']][$r['slot']] ?? null) {
                    $previous->update(['ends_on' => $this->day->copy()->subDay()->toDateString()]);
                }

                $this->rations[$plan['code']][$r['slot']] = $batch->rations()->forceCreate([
                    'farm_id' => $this->farm->id,
                    'input_id' => $this->feeds[$r['feed']]->id,
                    'kg_per_head_per_day' => $r['kg'],
                    'starts_on' => $this->day->toDateString(),
                ]);
            }
        }
    }

    /** Réapprovisionne si besoin, puis distribue les rations du jour. */
    private function feedBatches(int $d): void
    {
        $needs = [];

        foreach ($this->batches as $code => $batch) {
            $batch->refresh();
            if ($batch->status !== BatchStatus::Active) {
                continue;
            }

            foreach ($this->rations[$code] ?? [] as $ration) {
                $kg = (float) $ration->kg_per_head_per_day * $batch->current_headcount * $this->random(0.95, 1.05);
                $needs[$this->feedKeys[$ration->input_id]][] = [$batch, round($kg * 2) / 2];
            }
        }

        foreach ($needs as $key => $items) {
            $input = $this->feeds[$key]->fresh();
            $total = array_sum(array_column($items, 1));
            $stock = (float) $input->quantity_available;
            $frozen = isset($this->options['freeze'][$key]) && $d >= $this->options['freeze'][$key];

            if (! $frozen && $stock < $total * $this->options['reorder_days']) {
                $quantity = ceil($total * $this->options['order_days'] / self::BAG_KG) * self::BAG_KG;
                $price = round($this->options['feed_prices'][$key] * (1 + 0.0003 * $d) / 10) * 10;

                $this->at(6, 30);
                app(StockService::class)->receive($input, $quantity, $price, $this->manager,
                    'Livraison provenderie — BL '.$this->day->format('Ymd').'-'.strtoupper(substr($key, 0, 3)));
                $stock += $quantity;
            }

            // Stock insuffisant (réapprovisionnement bloqué) : on distribue ce qui reste.
            $ratio = $stock < $total ? $stock / $total : 1.0;

            $this->at(7);
            foreach ($items as [$batch, $kg]) {
                $kg = floor($kg * $ratio * 2) / 2;
                if ($kg > 0) {
                    app(FeedDistributionService::class)->distribute($batch, $input->fresh(), $kg, $this->technician());
                }
            }
        }
    }

    private function recordActivities(array $plans, int $d): void
    {
        foreach ($plans as $plan) {
            $batch = $this->batches[$plan['code']] ?? null;
            if (! $batch || $batch->fresh()->status !== BatchStatus::Active) {
                continue;
            }

            $age = $d - $plan['start'];
            $heads = $batch->fresh()->current_headcount;

            match (true) {
                $age === 0 => $this->activity($batch, 'cleaning', 'Nettoyage et désinfection à la chaux vive avant l\'entrée des animaux.', 0, ['chaux', 25]),
                $age === 10 => $this->activity($batch, 'vaccination', "Vaccination contre le rouget ({$heads} animaux).", 45000, ['vaccin', $heads]),
                $age === 14 => $this->activity($batch, 'treatment', "Déparasitage à l'ivermectine ({$heads} animaux).", 0, ['ivermectine', $heads]),
                $age > 0 && $age % 30 === 0 => $this->activity($batch, 'weighing', sprintf(
                    'Pesée de contrôle sur 10 animaux : poids moyen %s kg.',
                    number_format($plan['weight'] + $age * $plan['daily_gain'] * $this->random(0.95, 1.05), 1, ',', ' '),
                )),
                $age > 0 && $age % 7 === 0 => $this->activity($batch, 'cleaning', 'Nettoyage des cases et des abreuvoirs.'),
                default => null,
            };

            if ($age === 0) {
                $this->activity($batch, 'transfer', sprintf(
                    'Arrivée de %d animaux dans %s (poids moyen %s kg).', $plan['heads'], $plan['building']->name, number_format($plan['weight'], 1, ',', ' '),
                ));
            }
        }
    }

    private function recordOutputs(array $plans, int $d): void
    {
        foreach ($plans as $plan) {
            $batch = $this->batches[$plan['code']] ?? null;
            if (! $batch) {
                continue;
            }
            $age = $d - $plan['start'];

            foreach ($plan['mortalities'] ?? [] as [$at, $heads, $note]) {
                if ($at === $age) {
                    app(BatchOutputService::class)->record($batch, [
                        'type' => 'mortality', 'head_count' => $heads, 'occurred_on' => $this->day->toDateString(), 'notes' => $note,
                    ], $this->technician());
                }
            }

            foreach ($plan['sales'] ?? [] as [$at, $heads, $avgWeight]) {
                if ($at !== $age) {
                    continue;
                }
                $heads = min($heads, $batch->fresh()->current_headcount);
                $weight = round($heads * $avgWeight * $this->random(0.98, 1.02) * 2) / 2;
                $pricePerKg = $this->options['sale_price_per_kg'] * (1 + 0.0002 * $d);

                app(BatchOutputService::class)->record($batch, [
                    'type' => 'sale', 'head_count' => $heads, 'total_weight_kg' => $weight,
                    'occurred_on' => $this->day->toDateString(), 'sale_amount' => round($weight * $pricePerKg, -3),
                    'notes' => 'Vente à l\'abattoir, pesée à l\'enlèvement.',
                ], $this->manager);

                $this->expense(ExpenseCategory::Transport, "Transport de {$heads} porcs vers l'abattoir", 90000, $batch);
            }
        }
    }

    private function completeBatches(array $plans, int $d): void
    {
        foreach ($plans as $plan) {
            $batch = $this->batches[$plan['code']] ?? null;
            if ($batch && isset($plan['complete']) && $d - $plan['start'] === $plan['complete']) {
                app(BatchService::class)->complete($batch->fresh(), $this->day->copy());
            }
        }
    }

    /** Dépenses et recettes courantes, selon le jour du mois. */
    private function monthlyBookkeeping(): void
    {
        $month = $this->day->translatedFormat('F Y');

        match ($this->day->day) {
            5 => $this->expense(ExpenseCategory::Energy, "Facture JIRAMA (électricité et eau) — {$month}",
                round($this->random(...$this->options['energy']), -3)),
            20 => $this->revenue(RevenueCategory::ManureSale, "Vente de fumier séché — {$month}",
                round($this->random(...$this->options['manure']), -3)),
            28 => $this->expense(ExpenseCategory::Labor, "Salaires des soigneurs — {$month}", $this->options['salaries']),
            default => null,
        };
    }

    // --- Outils ----------------------------------------------------------------

    private function activity(Batch $batch, string $type, string $description, int $cost = 0, ?array $supply = null): void
    {
        $technician = $this->technician();

        if ($supply && isset($this->supplies[$supply[0]])) {
            $this->useSupply($supply[0], $supply[1], "{$description} Lot {$batch->code}.");
        }

        app(ActivityService::class)->create($batch, [
            'type' => $type, 'performed_at' => now(), 'description' => $description, 'cost' => $cost, 'user_id' => $technician->id,
        ], $technician);
    }

    /**
     * Sortie de stock d'un produit vétérinaire ou d'hygiène. Le responsable
     * réassortit avant de passer sous le seuil d'alerte.
     */
    private function useSupply(string $key, int|float $quantity, string $reason): void
    {
        $input = $this->supplies[$key]->fresh();

        if ((float) $input->quantity_available - $quantity <= (float) $input->alert_threshold) {
            app(StockService::class)->receive($input, max($quantity * 3, 50), $input->unit_price, $this->manager, 'Réassort pharmacie vétérinaire');
        }

        app(StockService::class)->withdraw($input->fresh(), $quantity, $this->manager, $reason);
    }

    private function expense(ExpenseCategory $category, string $label, int|float $amount, ?Batch $batch = null): void
    {
        $expense = new Expense([
            'category' => $category, 'label' => $label, 'amount' => $amount,
            'spent_on' => $this->day->toDateString(), 'batch_id' => $batch?->id,
        ]);
        $expense->forceFill(['farm_id' => $this->farm->id, 'user_id' => $this->manager->id])->save();
    }

    private function revenue(RevenueCategory $category, string $label, int|float $amount): void
    {
        $revenue = new Revenue([
            'category' => $category, 'label' => $label, 'amount' => $amount, 'received_on' => $this->day->toDateString(),
        ]);
        $revenue->forceFill(['farm_id' => $this->farm->id, 'user_id' => $this->manager->id])->save();
    }

    /** Les techniciens se relaient d'une tâche à l'autre. */
    private function technician(): User
    {
        return $this->technicians[$this->turn++ % count($this->technicians)];
    }

    private function at(int $hour, int $minute = 0): void
    {
        Carbon::setTestNow($this->day->copy()->setTime($hour, $minute));
    }

    private function random(float $min, float $max): float
    {
        return $min + mt_rand() / mt_getrandmax() * ($max - $min);
    }
}
