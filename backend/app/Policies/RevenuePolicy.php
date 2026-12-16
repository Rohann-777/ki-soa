<?php

namespace App\Policies;

use App\Models\Revenue;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class RevenuePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('view-finances');
    }

    public function view(User $user, Revenue $revenue): bool
    {
        return $user->can('view-finances') && $user->sharesFarmWith($revenue);
    }

    public function create(User $user): bool
    {
        return $user->can('view-finances');
    }

    public function update(User $user, Revenue $revenue): Response
    {
        if (! $this->view($user, $revenue)) {
            return Response::deny();
        }

        return $revenue->isAutomatic()
            ? Response::deny("Cette recette provient d'une vente d'animaux : annulez ou corrigez la sortie du lot.")
            : Response::allow();
    }

    public function delete(User $user, Revenue $revenue): Response
    {
        return $this->update($user, $revenue);
    }
}
