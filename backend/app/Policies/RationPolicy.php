<?php

namespace App\Policies;

use App\Models\Ration;
use App\Models\User;

/**
 * Le plan d'alimentation est défini par le responsable ;
 * le technicien le consulte pour savoir quoi distribuer.
 */
class RationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isFarmStaff();
    }

    public function create(User $user): bool
    {
        return $user->isManager();
    }

    public function update(User $user, Ration $ration): bool
    {
        return $user->isManager() && $user->sharesFarmWith($ration);
    }

    public function delete(User $user, Ration $ration): bool
    {
        return $user->isManager() && $user->sharesFarmWith($ration);
    }
}
