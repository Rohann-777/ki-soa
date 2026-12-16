<?php

namespace App\Services\Stock;

use App\Models\Input;

/**
 * Résultat de la vérification du journal de stock d'un intrant.
 */
final class LedgerReport
{
    /**
     * @param  list<array{movement_id: int|null, problem: string}>  $problems
     */
    public function __construct(
        public readonly Input $input,
        public readonly int $movementsChecked,
        public readonly array $problems,
    ) {}

    public function isIntact(): bool
    {
        return $this->problems === [];
    }

    public function toArray(): array
    {
        return [
            'input_id' => $this->input->id,
            'input_name' => $this->input->name,
            'intact' => $this->isIntact(),
            'movements_checked' => $this->movementsChecked,
            'problems' => $this->problems,
        ];
    }
}
