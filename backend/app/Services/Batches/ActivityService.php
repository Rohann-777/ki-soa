<?php

namespace App\Services\Batches;

use App\Enums\BatchStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Activity;
use App\Models\Batch;
use App\Models\Expense;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Activités techniques et dépense associée à leur coût.
 *
 * L'activité et sa dépense sont toujours écrites dans la même transaction :
 * le coût affiché sur l'activité et la dépense en comptabilité ne peuvent
 * pas diverger.
 */
final class ActivityService
{
    public function create(Batch $batch, array $data, User $actor): Activity
    {
        $this->ensureBatchAcceptsActivity($batch, Carbon::parse($data['performed_at']));

        return DB::transaction(function () use ($batch, $data, $actor) {
            $activity = new Activity([
                'batch_id' => $batch->id,
                'user_id' => $data['user_id'] ?? $actor->id,
                'type' => $data['type'],
                'performed_at' => $data['performed_at'],
                'description' => $data['description'] ?? null,
                'cost' => $data['cost'] ?? 0,
            ]);
            $activity->farm_id = $batch->farm_id;
            $activity->save();

            $this->syncExpense($activity, $actor);

            return $activity;
        });
    }

    public function update(Activity $activity, array $data, User $actor): Activity
    {
        if (isset($data['performed_at'])) {
            $this->ensureBatchAcceptsActivity($activity->batch, Carbon::parse($data['performed_at']));
        }

        if (array_key_exists('cost', $data)) {
            $data['cost'] ??= 0;   // coût effacé = activité sans coût
        }

        return DB::transaction(function () use ($activity, $data, $actor) {
            $activity->update($data);
            $this->syncExpense($activity, $actor);

            return $activity;
        });
    }

    public function delete(Activity $activity): void
    {
        DB::transaction(function () use ($activity) {
            $activity->expense()->delete();
            $activity->delete();
        });
    }

    /**
     * Crée, met à jour ou supprime la dépense selon le coût de l'activité.
     */
    private function syncExpense(Activity $activity, User $actor): void
    {
        $expense = $activity->expense()->first();

        if (bccomp($activity->cost, '0', 2) <= 0) {
            $expense?->delete();

            return;
        }

        $attributes = [
            'batch_id' => $activity->batch_id,
            'category' => $activity->type->expenseCategory(),
            'label' => "{$activity->type->label()} — lot {$activity->batch->code}",
            'amount' => $activity->cost,
            'spent_on' => $activity->performed_at->toDateString(),
        ];

        if ($expense) {
            $expense->update($attributes);

            return;
        }

        $expense = new Expense($attributes);
        $expense->forceFill([
            'farm_id' => $activity->farm_id,
            'user_id' => $actor->id,
            'activity_id' => $activity->id,
        ])->save();
    }

    private function ensureBatchAcceptsActivity(Batch $batch, CarbonInterface $performedAt): void
    {
        if (in_array($batch->status, [BatchStatus::Completed, BatchStatus::Cancelled], true)) {
            throw new BusinessRuleException("Le lot {$batch->code} est {$batch->status->label()} : on ne peut plus y enregistrer d'activité.");
        }

        if ($performedAt->isFuture()) {
            throw new BusinessRuleException('Une activité ne peut pas être datée dans le futur.');
        }

        // Un lot planifié peut recevoir des activités préparatoires (nettoyage du bâtiment…).
        if ($batch->status === BatchStatus::Active && $performedAt->lt($batch->started_on)) {
            throw new BusinessRuleException("Le lot {$batch->code} n'avait pas encore commencé à cette date.");
        }
    }
}
