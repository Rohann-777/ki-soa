<?php

namespace App\Policies;

use App\Models\Expense;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Dépenses : réservées au responsable (via la Gate "view-finances").
 * Une dépense générée par un achat ou une activité ne se modifie pas
 * directement : le refus explique pourquoi (Response::deny).
 */
class ExpensePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('view-finances');
    }

    public function view(User $user, Expense $expense): bool
    {
        return $user->can('view-finances') && $user->sharesFarmWith($expense);
    }

    public function create(User $user): bool
    {
        return $user->can('view-finances');
    }

    public function update(User $user, Expense $expense): Response
    {
        if (! $this->view($user, $expense)) {
            return Response::deny();
        }

        return $expense->isAutomatic()
            ? Response::deny("Cette dépense provient d'un achat d'intrant ou d'une activité : modifiez l'opération d'origine.")
            : Response::allow();
    }

    public function delete(User $user, Expense $expense): Response
    {
        return $this->update($user, $expense);
    }
}
