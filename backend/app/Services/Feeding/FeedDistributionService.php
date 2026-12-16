<?php

namespace App\Services\Feeding;

use App\Enums\BatchStatus;
use App\Enums\InputCategory;
use App\Exceptions\BusinessRuleException;
use App\Models\Batch;
use App\Models\FeedDistribution;
use App\Models\Input;
use App\Models\User;
use App\Services\Stock\StockService;
use App\Support\Decimal;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Module spécialisé "Alimentation" : distribution d'un aliment à un lot.
 *
 * Contrainte métier de l'affectation : le stock d'aliment ne doit jamais
 * devenir négatif lors d'une distribution.
 */
final class FeedDistributionService
{
    public function __construct(private readonly StockService $stock) {}

    public function distribute(
        Batch $batch,
        Input $input,
        int|float|string $quantityKg,
        User $user,
        ?CarbonInterface $distributedAt = null,
        ?string $notes = null,
    ): FeedDistribution {
        $quantity = Decimal::normalize($quantityKg);
        $at = ($distributedAt ?? now())->toImmutable()->startOfSecond();

        $this->ensureDistributionIsAllowed($batch, $input, $quantity, $at);

        // Transaction : les 4 étapes réussissent ensemble ou sont toutes annulées.
        return DB::transaction(function () use ($batch, $input, $quantity, $user, $at, $notes) {
            // Verrou exclusif sur l'aliment : une distribution concurrente
            // sur le même aliment attend ici la fin de celle-ci.
            $locked = $this->stock->lockInput($input);

            // 1-3. Consommation : mouvement chaîné et scellé, stock diminué
            //      (refus si le stock deviendrait négatif).
            $movement = $this->stock->consume($locked, $quantity, $user, $batch, $at, "Distribution au lot {$batch->code}");

            // 4. Rattachement de la consommation au lot.
            $distribution = new FeedDistribution([
                'batch_id' => $batch->id,
                'input_id' => $locked->id,
                'quantity_kg' => $quantity,
                'distributed_at' => $at,
                'notes' => $notes,
            ]);
            $distribution->forceFill([
                'farm_id' => $batch->farm_id,
                'user_id' => $user->id,
                'stock_movement_id' => $movement->id,
            ])->save();

            return $distribution;
        });
    }

    /**
     * Règles vérifiées avant d'ouvrir la transaction. Elles sont contrôlées ici,
     * et pas seulement dans la Form Request, car le service peut être appelé
     * depuis ailleurs que l'API (commande, job, seeder).
     */
    private function ensureDistributionIsAllowed(Batch $batch, Input $input, string $quantity, CarbonInterface $at): void
    {
        if (bccomp($quantity, '0', 3) <= 0) {
            throw new BusinessRuleException('La quantité distribuée doit être strictement positive.');
        }

        if ((int) $batch->farm_id !== (int) $input->farm_id) {
            throw new BusinessRuleException("Le lot et l'aliment n'appartiennent pas à la même exploitation.");
        }

        if ($input->category !== InputCategory::Feed) {
            throw new BusinessRuleException("« {$input->name} » n'est pas un aliment : il ne peut pas être distribué.");
        }

        if (! $input->is_active) {
            throw new BusinessRuleException("L'aliment « {$input->name} » est désactivé.");
        }

        if ($batch->status !== BatchStatus::Active) {
            throw new BusinessRuleException("Le lot {$batch->code} n'est pas en cours ({$batch->status->label()}) : impossible de lui distribuer de l'aliment.");
        }

        if ($at->isFuture()) {
            throw new BusinessRuleException('Une distribution ne peut pas être datée dans le futur.');
        }

        if ($at->lt($batch->started_on)) {
            throw new BusinessRuleException("Le lot {$batch->code} n'avait pas encore commencé à cette date.");
        }
    }
}
