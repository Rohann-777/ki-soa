<?php

namespace App\Services\Batches;

use App\Enums\BatchStatus;
use App\Enums\BuildingState;
use App\Events\CampaignCompleted;
use App\Exceptions\BusinessRuleException;
use App\Models\Batch;
use App\Models\Building;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Création et cycle de vie des lots (campagnes de l'élevage porcin).
 */
final class BatchService
{
    /**
     * Crée un lot dans un bâtiment en respectant sa capacité.
     *
     * Le bâtiment est verrouillé pendant la vérification : deux lots créés en
     * même temps dans le même bâtiment ne peuvent pas, ensemble, dépasser
     * le nombre de places.
     */
    public function create(array $data, User $user): Batch
    {
        return DB::transaction(function () use ($data, $user) {
            $building = Building::query()->whereKey($data['building_id'])->lockForUpdate()->firstOrFail();

            if ($building->state !== BuildingState::Operational) {
                throw new BusinessRuleException("Le bâtiment {$building->code} est {$building->state->label()} : il ne peut pas accueillir de lot.");
            }

            $this->ensureCapacity($building, (int) $data['initial_headcount']);

            $batch = new Batch($data);
            $batch->farm_id = $user->farm_id;
            $batch->status ??= BatchStatus::Planned;
            $batch->save();

            return $batch->refresh();
        });
    }

    /** Planifié → en cours. */
    public function start(Batch $batch): Batch
    {
        return $this->transition($batch, BatchStatus::Active, function (Batch $locked) {
            // Un lot démarré en avance prend la date du jour.
            if ($locked->started_on->isFuture()) {
                $locked->started_on = today();
            }
        });
    }

    /**
     * En cours → terminé. Un lot ne se clôture qu'une fois tous ses animaux
     * sortis (vendus, réformés ou morts) : sinon des animaux "disparaîtraient".
     */
    public function complete(Batch $batch, CarbonInterface $endedOn): Batch
    {
        $completed = $this->transition($batch, BatchStatus::Completed, function (Batch $locked) use ($endedOn) {
            if ($locked->current_headcount > 0) {
                throw new BusinessRuleException("Il reste {$locked->current_headcount} animal(aux) dans le lot {$locked->code} : enregistrez leurs sorties avant de le clôturer.");
            }

            if ($endedOn->lt($locked->started_on) || $endedOn->isFuture()) {
                throw new BusinessRuleException('La date de fin doit être comprise entre le début du lot et aujourd\'hui.');
            }

            $locked->ended_on = $endedOn;
        });

        CampaignCompleted::dispatch($completed);

        return $completed;
    }

    /** Planifié → annulé (le lot n'a jamais commencé). */
    public function cancel(Batch $batch): Batch
    {
        return $this->transition($batch, BatchStatus::Cancelled);
    }

    /**
     * Applique une transition de statut sur le lot verrouillé : on relit le
     * statut réel en base, pour qu'une autre requête ne l'ait pas changé entre-temps.
     */
    private function transition(Batch $batch, BatchStatus $next, ?callable $rules = null): Batch
    {
        return DB::transaction(function () use ($batch, $next, $rules) {
            $locked = Batch::query()->whereKey($batch->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->status->canTransitionTo($next)) {
                throw new BusinessRuleException("Transition impossible : un lot « {$locked->status->label()} » ne peut pas passer à « {$next->label()} ».");
            }

            if ($rules) {
                $rules($locked);
            }

            $locked->status = $next;
            $locked->save();

            return $locked;
        });
    }

    private function ensureCapacity(Building $building, int $additional): void
    {
        $occupied = (int) Batch::query()
            ->where('building_id', $building->id)
            ->whereIn('status', BatchStatus::occupying())
            ->sum('current_headcount');

        if ($occupied + $additional > $building->capacity) {
            throw new BusinessRuleException(sprintf(
                'Capacité dépassée : %s compte %d places, %d déjà occupées ou réservées, %d demandées.',
                $building->name, $building->capacity, $occupied, $additional,
            ));
        }
    }
}
