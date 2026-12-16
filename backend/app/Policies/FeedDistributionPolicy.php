<?php

namespace App\Policies;

use App\Models\FeedDistribution;
use App\Models\User;

/**
 * Responsable et technicien distribuent l'aliment et consultent les distributions.
 *
 * Pas de modification ni de suppression : une distribution a produit un
 * mouvement scellé dans le journal. Une erreur se corrige par un ajustement
 * d'inventaire, qui laisse une trace.
 */
class FeedDistributionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isFarmStaff();
    }

    public function view(User $user, FeedDistribution $distribution): bool
    {
        return $user->isFarmStaff() && $user->sharesFarmWith($distribution);
    }

    public function create(User $user): bool
    {
        return $user->isFarmStaff();
    }
}
