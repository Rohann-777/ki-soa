<?php

namespace App\Policies;

use App\Enums\BatchOutputType;
use App\Models\BatchOutput;
use App\Models\User;

/**
 * Le technicien constate et enregistre les mortalités.
 * Les ventes et réformes (décisions commerciales) relèvent du responsable.
 */
class BatchOutputPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isFarmStaff();
    }

    /**
     * Policy avec argument supplémentaire : le type de sortie.
     * Appel : $user->can('create', [BatchOutput::class, 'mortality'])
     */
    public function create(User $user, ?string $type = null): bool
    {
        if ($type === BatchOutputType::Mortality->value) {
            return $user->isFarmStaff();
        }

        return $user->isManager();
    }

    public function delete(User $user, BatchOutput $output): bool
    {
        return $user->isManager() && $user->sharesFarmWith($output);
    }
}
