<?php

namespace App\Policies;

use App\Models\Production;
use App\Models\User;

class ProductionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isFarmStaff();
    }

    public function view(User $user, Production $production): bool
    {
        return $user->isFarmStaff() && $user->sharesFarmWith($production);
    }

    public function create(User $user): bool
    {
        return $user->isManager();
    }

    public function update(User $user, Production $production): bool
    {
        return $user->isManager() && $user->sharesFarmWith($production);
    }

    public function delete(User $user, Production $production): bool
    {
        return $user->isManager() && $user->sharesFarmWith($production);
    }
}
