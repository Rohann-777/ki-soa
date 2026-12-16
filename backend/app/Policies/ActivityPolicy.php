<?php

namespace App\Policies;

use App\Models\Activity;
use App\Models\User;

/**
 * Tout le personnel enregistre des activités.
 * Le responsable corrige n'importe quelle activité de son exploitation ;
 * un technicien ne corrige que les siennes, et seulement pendant 48 h.
 */
class ActivityPolicy
{
    /** Délai pendant lequel un technicien peut corriger sa propre saisie. */
    public const AUTHOR_EDIT_WINDOW_HOURS = 48;

    public function viewAny(User $user): bool
    {
        return $user->isFarmStaff();
    }

    public function view(User $user, Activity $activity): bool
    {
        return $user->isFarmStaff() && $user->sharesFarmWith($activity);
    }

    public function create(User $user): bool
    {
        return $user->isFarmStaff();
    }

    public function update(User $user, Activity $activity): bool
    {
        if (! $user->sharesFarmWith($activity)) {
            return false;
        }

        if ($user->isManager()) {
            return true;
        }

        return $user->isTechnician()
            && (int) $activity->user_id === (int) $user->id
            && $activity->created_at->gt(now()->subHours(self::AUTHOR_EDIT_WINDOW_HOURS));
    }

    public function delete(User $user, Activity $activity): bool
    {
        return $this->update($user, $activity);
    }
}
