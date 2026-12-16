<?php

namespace App\Policies;

use App\Models\Building;
use App\Models\User;

/**
 * Responsable : gestion complète des bâtiments de son exploitation.
 * Technicien : consultation uniquement.
 * Administrateur : aucun accès (il ne gère pas les données d'élevage).
 *
 * Le contrôle sharesFarmWith() double le scope global FarmScope :
 * si l'un des deux était oublié ou contourné, l'autre protège encore.
 */
class BuildingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isFarmStaff();
    }

    public function view(User $user, Building $building): bool
    {
        return $user->isFarmStaff() && $user->sharesFarmWith($building);
    }

    public function create(User $user): bool
    {
        return $user->isManager();
    }

    public function update(User $user, Building $building): bool
    {
        return $user->isManager() && $user->sharesFarmWith($building);
    }

    public function delete(User $user, Building $building): bool
    {
        return $user->isManager() && $user->sharesFarmWith($building);
    }
}
