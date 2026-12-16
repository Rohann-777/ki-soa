<?php

namespace App\Services\Stock;

use App\Enums\StockMovementType;
use App\Events\StockCritical;
use App\Events\StockMovementRecorded;
use App\Exceptions\BusinessRuleException;
use App\Exceptions\InsufficientStockException;
use App\Models\Batch;
use App\Models\Expense;
use App\Models\Input;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\Decimal;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Seul point d'entrée pour modifier un stock.
 *
 * Chaque opération suit le même schéma :
 *   1. ouvrir une transaction ;
 *   2. verrouiller la ligne de l'intrant (SELECT … FOR UPDATE) ;
 *   3. calculer le nouveau solde et refuser s'il devient négatif ;
 *   4. créer le mouvement chaîné et scellé (HMAC) ;
 *   5. mettre à jour le stock de l'intrant ;
 *   6. valider (commit) — ou tout annuler (rollback) si une étape échoue.
 *
 * Concurrence : deux opérations simultanées sur le même intrant sont
 * sérialisées par le verrou. La seconde attend la fin de la première, puis lit
 * le stock déjà diminué : elle ne peut pas consommer une quantité disparue.
 */
final class StockService
{
    public function __construct(private readonly LedgerSigner $signer) {}

    /**
     * Crée un intrant et, si une quantité est fournie, son mouvement de stock initial.
     */
    public function createInput(array $attributes, int|float|string|null $initialQuantity, User $user): Input
    {
        $initialQuantity = Decimal::normalize($initialQuantity) ?? '0.000';

        return DB::transaction(function () use ($attributes, $initialQuantity, $user) {
            $input = new Input($attributes);
            $input->farm_id = $user->farm_id;
            $input->save();

            if (bccomp($initialQuantity, '0', 3) > 0) {
                $locked = $this->lockInput($input);
                $this->append($locked, StockMovementType::Initial, $initialQuantity, $user, [
                    'unit_price' => Decimal::normalize($input->unit_price, 2),
                    'reason' => 'Stock initial',
                ]);
            }

            return $input->refresh();
        });
    }

    /**
     * Entrée en stock (achat / livraison). Crée la dépense correspondante :
     * c'est à l'achat, et non à la consommation, que l'aliment est payé.
     */
    public function receive(Input $input, int|float|string $quantity, int|float|string|null $unitPrice, User $user, ?string $reason = null): StockMovement
    {
        $quantity = $this->positive($quantity);
        $unitPrice = Decimal::normalize($unitPrice ?? $input->unit_price, 2);

        return DB::transaction(function () use ($input, $quantity, $unitPrice, $user, $reason) {
            $locked = $this->lockInput($input);

            $movement = $this->append($locked, StockMovementType::Entry, $quantity, $user, [
                'unit_price' => $unitPrice,
                'reason' => $reason ?? 'Réception',
            ]);

            // Le dernier prix d'achat sert à valoriser le stock et les consommations.
            $locked->forceFill(['unit_price' => $unitPrice])->save();

            $expense = new Expense([
                'category' => $locked->category->expenseCategory(),
                'label' => sprintf('Achat %s %s — %s', Decimal::format($quantity), $locked->unit, $locked->name),
                'amount' => Decimal::normalize(bcmul($quantity, $unitPrice, 5), 2),
                'spent_on' => $movement->moved_at->toDateString(),
            ]);
            $expense->forceFill([
                'farm_id' => $locked->farm_id,
                'user_id' => $user->id,
                'stock_movement_id' => $movement->id,
            ])->save();

            return $movement;
        });
    }

    /**
     * Sortie hors consommation (perte, casse, produit périmé…).
     */
    public function withdraw(Input $input, int|float|string $quantity, User $user, string $reason): StockMovement
    {
        $quantity = $this->positive($quantity);

        return DB::transaction(function () use ($input, $quantity, $user, $reason) {
            $locked = $this->lockInput($input);

            return $this->append($locked, StockMovementType::Exit, '-'.$quantity, $user, ['reason' => $reason]);
        });
    }

    /**
     * Ajustement d'inventaire : on saisit la quantité comptée physiquement,
     * le service enregistre l'écart (positif ou négatif) avec le stock théorique.
     */
    public function adjust(Input $input, int|float|string $countedQuantity, User $user, string $reason): StockMovement
    {
        $counted = Decimal::normalize($countedQuantity);

        if (bccomp($counted, '0', 3) < 0) {
            throw new BusinessRuleException('La quantité comptée ne peut pas être négative.');
        }

        return DB::transaction(function () use ($input, $counted, $user, $reason) {
            $locked = $this->lockInput($input);
            $delta = bcsub($counted, Decimal::normalize($locked->quantity_available), 3);

            if (bccomp($delta, '0', 3) === 0) {
                throw new BusinessRuleException('Aucun écart avec le stock enregistré : rien à ajuster.');
            }

            return $this->append($locked, StockMovementType::Adjustment, $delta, $user, ['reason' => $reason]);
        });
    }

    /**
     * Consommation par un lot (distribution d'aliment).
     *
     * Appelée par un autre service DANS sa transaction, après lockInput() :
     * la consommation et l'enregistrement qui la justifie doivent être
     * validés ou annulés ensemble.
     *
     * La consommation est valorisée au dernier prix d'achat connu : ce prix,
     * scellé avec le mouvement, sert à calculer le coût alimentaire du lot.
     */
    public function consume(Input $lockedInput, string $quantity, User $user, Batch $batch, CarbonInterface $at, string $reason): StockMovement
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('consume() doit être appelée dans une transaction, après lockInput().');
        }

        return $this->append($lockedInput, StockMovementType::Consumption, '-'.$this->positive($quantity), $user, [
            'batch_id' => $batch->id,
            'unit_price' => Decimal::normalize($lockedInput->unit_price, 2),
            'reason' => $reason,
        ], $at);
    }

    /**
     * Relit l'intrant en posant un verrou exclusif sur sa ligne jusqu'à la fin
     * de la transaction. Les autres transactions qui veulent le même verrou
     * attendent.
     */
    public function lockInput(Input $input): Input
    {
        return Input::query()->whereKey($input->getKey())->lockForUpdate()->firstOrFail();
    }

    /**
     * Ajoute un mouvement au journal de l'intrant verrouillé et met à jour le stock.
     *
     * @param  string  $delta  variation signée, normalisée à 3 décimales
     */
    private function append(Input $locked, StockMovementType $type, string $delta, User $user, array $extra = [], ?CarbonInterface $at = null): StockMovement
    {
        $before = Decimal::normalize($locked->quantity_available);
        $after = bcadd($before, $delta, 3);

        if (bccomp($after, '0', 3) < 0) {
            throw new InsufficientStockException($locked, $before, ltrim($delta, '-'));
        }

        // Dernier sceau de la chaîne de cet intrant. Lecture verrouillante :
        // elle voit toujours la dernière version validée, même si la
        // transaction a lu d'autres données avant d'obtenir le verrou.
        $previousHash = StockMovement::query()
            ->where('input_id', $locked->id)
            ->orderByDesc('id')
            ->lockForUpdate()
            ->value('hash') ?? StockMovement::GENESIS_HASH;

        $movement = (new StockMovement)->forceFill([
            'farm_id' => $locked->farm_id,
            'input_id' => $locked->id,
            'batch_id' => $extra['batch_id'] ?? null,
            'user_id' => $user->id,
            'type' => $type,
            'quantity' => $delta,
            'stock_before' => $before,
            'stock_after' => $after,
            'unit_price' => $extra['unit_price'] ?? null,
            'reason' => $extra['reason'] ?? null,
            'moved_at' => ($at ?? now())->toImmutable()->startOfSecond(),
            'previous_hash' => $previousHash,
        ]);
        $movement->hash = $this->signer->seal($movement);
        $movement->save();

        $locked->forceFill(['quantity_available' => $after])->save();

        // Diffusés après le commit seulement (ShouldDispatchAfterCommit).
        StockMovementRecorded::dispatch($movement);

        $threshold = Decimal::normalize($locked->alert_threshold);
        if (bccomp($before, $threshold, 3) > 0 && bccomp($after, $threshold, 3) <= 0) {
            StockCritical::dispatch($locked, $after);
        }

        return $movement;
    }

    private function positive(int|float|string $quantity): string
    {
        $quantity = Decimal::normalize($quantity);

        if (bccomp($quantity, '0', 3) <= 0) {
            throw new BusinessRuleException('La quantité doit être strictement positive.');
        }

        return $quantity;
    }
}
