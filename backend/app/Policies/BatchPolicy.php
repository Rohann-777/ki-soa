<?php

namespace App\Policies;

use App\Models\Batch;
use App\Models\User;

/**
 * Responsable : création, modification et cycle de vie des lots.
 * Technicien : consultation (il agit sur les lots via les activités,
 * les distributions et les mortalités).
 */
class BatchPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isFarmStaff();
    }

    public function view(User $user, Batch $batch): bool
    {
        return $user->isFarmStaff() && $user->sharesFarmWith($batch);
    }

    public function create(User $user): bool
    {
        return $user->isManager();
    }

    public function update(User $user, Batch $batch): bool
    {
        return $user->isManager() && $user->sharesFarmWith($batch);
    }

    /** Démarrer, clôturer ou annuler. */
    public function changeStatus(User $user, Batch $batch): bool
    {
        return $user->isManager() && $user->sharesFarmWith($batch);
    }

    public function delete(User $user, Batch $batch): bool
    {
        return $user->isManager() && $user->sharesFarmWith($batch);
    }
}
