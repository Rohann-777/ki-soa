<?php

namespace App\Services\Batches;

use App\Enums\BatchOutputType;
use App\Enums\BatchStatus;
use App\Enums\RevenueCategory;
use App\Exceptions\BusinessRuleException;
use App\Models\Batch;
use App\Models\BatchOutput;
use App\Models\Revenue;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Sorties d'animaux d'un lot : ventes, mortalités, réformes.
 *
 * L'effectif du lot est modifié sous verrou : deux saisies simultanées
 * (ex. deux techniciens qui enregistrent des mortalités) ne peuvent pas
 * faire sortir plus d'animaux qu'il n'y en a.
 */
final class BatchOutputService
{
    public function record(Batch $batch, array $data, User $user): BatchOutput
    {
        $type = BatchOutputType::from($data['type']);
        $heads = (int) $data['head_count'];
        $occurredOn = Carbon::parse($data['occurred_on'])->startOfDay();

        return DB::transaction(function () use ($batch, $data, $user, $type, $heads, $occurredOn) {
            $locked = Batch::query()->whereKey($batch->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== BatchStatus::Active) {
                throw new BusinessRuleException("Le lot {$locked->code} n'est pas en cours : aucune sortie ne peut y être enregistrée.");
            }

            if ($occurredOn->lt($locked->started_on) || $occurredOn->isFuture()) {
                throw new BusinessRuleException('La date de sortie doit être comprise entre le début du lot et aujourd\'hui.');
            }

            if ($heads > $locked->current_headcount) {
                throw new BusinessRuleException("Le lot {$locked->code} ne compte que {$locked->current_headcount} animal(aux) : impossible d'en sortir {$heads}.");
            }

            $output = new BatchOutput([
                'type' => $type,
                'head_count' => $heads,
                'total_weight_kg' => Decimal::normalize($data['total_weight_kg'] ?? null),
                'occurred_on' => $occurredOn,
                'notes' => $data['notes'] ?? null,
            ]);
            $output->forceFill(['farm_id' => $locked->farm_id, 'batch_id' => $locked->id, 'user_id' => $user->id])->save();

            $locked->forceFill(['current_headcount' => $locked->current_headcount - $heads])->save();

            if ($type === BatchOutputType::Sale) {
                $this->recordSaleRevenue($locked, $output, $data, $user);
            }

            return $output;
        });
    }

    /**
     * Annule une saisie erronée : l'effectif est restauré et la recette
     * éventuelle supprimée, dans la même transaction.
     */
    public function cancel(BatchOutput $output): void
    {
        DB::transaction(function () use ($output) {
            $locked = Batch::query()->whereKey($output->batch_id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== BatchStatus::Active) {
                throw new BusinessRuleException("Le lot {$locked->code} est clôturé : ses sorties ne peuvent plus être annulées.");
            }

            $output->revenue()->delete();
            $output->delete();

            $locked->forceFill(['current_headcount' => $locked->current_headcount + $output->head_count])->save();
        });
    }

    private function recordSaleRevenue(Batch $batch, BatchOutput $output, array $data, User $user): void
    {
        $weight = $output->total_weight_kg ? ' ('.Decimal::format($output->total_weight_kg, 1).' kg)' : '';

        $revenue = new Revenue([
            'batch_id' => $batch->id,
            'category' => $data['revenue_category'] ?? RevenueCategory::PigSale,
            'label' => "Vente de {$output->head_count} animal(aux){$weight} — lot {$batch->code}",
            'amount' => Decimal::normalize($data['sale_amount'], 2),
            'received_on' => $output->occurred_on,
        ]);
        $revenue->forceFill(['farm_id' => $batch->farm_id, 'user_id' => $user->id, 'batch_output_id' => $output->id])->save();
    }
}
