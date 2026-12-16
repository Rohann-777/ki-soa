<?php

namespace App\Policies;

use App\Models\Input;
use App\Models\User;

/**
 * Responsable : gestion des intrants et des mouvements (réception, sortie,
 * inventaire). Technicien : consultation ; il consomme l'aliment uniquement au
 * travers des distributions (FeedDistributionPolicy).
 */
class InputPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isFarmStaff();
    }

    public function view(User $user, Input $input): bool
    {
        return $user->isFarmStaff() && $user->sharesFarmWith($input);
    }

    public function create(User $user): bool
    {
        return $user->isManager();
    }

    public function update(User $user, Input $input): bool
    {
        return $user->isManager() && $user->sharesFarmWith($input);
    }

    public function delete(User $user, Input $input): bool
    {
        return $user->isManager() && $user->sharesFarmWith($input);
    }

    /** Réception, sortie ou ajustement d'inventaire. */
    public function recordMovement(User $user, Input $input): bool
    {
        return $user->isManager() && $user->sharesFarmWith($input);
    }
}
