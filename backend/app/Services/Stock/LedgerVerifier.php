<?php

namespace App\Services\Stock;

use App\Models\Input;
use App\Models\StockMovement;
use App\Support\Decimal;

/**
 * Vérifie l'intégrité du journal de stock d'un intrant, mouvement par mouvement :
 *
 *   1. sceau     : le HMAC recalculé correspond au hash enregistré
 *                  (détecte une modification du contenu d'un mouvement) ;
 *   2. chaînage  : previous_hash = hash du mouvement précédent
 *                  (détecte une suppression, une insertion ou un réordonnancement) ;
 *   3. continuité: stock_before = stock_after du mouvement précédent ;
 *   4. équilibre : stock_after = stock_before + quantity ;
 *   5. solde     : le stock affiché sur l'intrant = dernier stock_after
 *                  (détecte une modification directe de inputs.quantity_available).
 */
final class LedgerVerifier
{
    public function __construct(private readonly LedgerSigner $signer) {}

    public function verify(Input $input): LedgerReport
    {
        $problems = [];
        $expectedPrevious = StockMovement::GENESIS_HASH;
        $expectedBefore = '0.000';
        $count = 0;

        $movements = StockMovement::query()->where('input_id', $input->id)->lazyById(500);

        foreach ($movements as $movement) {
            $count++;
            $before = Decimal::normalize($movement->stock_before);
            $after = Decimal::normalize($movement->stock_after);

            if (! $this->signer->isAuthentic($movement)) {
                $problems[] = $this->problem($movement, 'Sceau invalide : le contenu de ce mouvement a été modifié.');
            }

            if ($movement->previous_hash !== $expectedPrevious) {
                $problems[] = $this->problem($movement, 'Chaînage rompu : un mouvement précédent a été supprimé, inséré ou modifié.');
            }

            if (bccomp($before, $expectedBefore, 3) !== 0) {
                $problems[] = $this->problem($movement, "Discontinuité : stock avant = {$before}, attendu {$expectedBefore}.");
            }

            if (bccomp(bcadd($before, Decimal::normalize($movement->quantity), 3), $after, 3) !== 0) {
                $problems[] = $this->problem($movement, 'Solde incohérent : stock après ≠ stock avant + quantité.');
            }

            $expectedPrevious = $movement->hash;
            $expectedBefore = $after;
        }

        // Relecture en base : on ne se fie pas à l'objet éventuellement en mémoire.
        $displayed = Decimal::normalize(Input::query()->whereKey($input->id)->value('quantity_available'));

        if (bccomp($displayed, $expectedBefore, 3) !== 0) {
            $problems[] = [
                'movement_id' => null,
                'problem' => "Le stock affiché ({$displayed}) ne correspond pas au journal ({$expectedBefore}).",
            ];
        }

        return new LedgerReport($input, $count, $problems);
    }

    private function problem(StockMovement $movement, string $message): array
    {
        return ['movement_id' => $movement->id, 'problem' => $message];
    }
}
