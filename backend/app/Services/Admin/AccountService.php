<?php

namespace App\Services\Admin;

use App\Enums\UserRole;
use App\Exceptions\BusinessRuleException;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Gestion des comptes par l'administrateur de la plateforme.
 *
 * Opérations sensibles : chaque création, changement de rôle et
 * (dés)activation est consigné dans le journal de sécurité.
 */
final class AccountService
{
    public function create(array $data, User $admin): User
    {
        $role = UserRole::from($data['role']);

        $user = new User([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'phone' => $data['phone'] ?? null,
        ]);
        // Champs protégés du mass assignment : affectation explicite.
        $user->role = $role;
        $user->farm_id = $role === UserRole::Admin ? null : $data['farm_id'];
        $user->is_active = $data['is_active'] ?? true;
        $user->save();

        Log::channel('security')->info('Compte créé', [
            'by' => $admin->id, 'user_id' => $user->id, 'role' => $role->value, 'farm_id' => $user->farm_id,
        ]);

        return $user;
    }

    public function update(User $user, array $data, User $admin): User
    {
        if ($user->is($admin) && (($data['is_active'] ?? true) === false || isset($data['role']))) {
            throw new BusinessRuleException('Vous ne pouvez ni désactiver votre propre compte ni changer votre propre rôle.');
        }

        return DB::transaction(function () use ($user, $data, $admin) {
            $user->fill(array_intersect_key($data, array_flip(['name', 'email', 'phone', 'password'])));

            if (isset($data['role']) && $data['role'] !== $user->role->value) {
                Log::channel('security')->warning('Rôle modifié', [
                    'by' => $admin->id, 'user_id' => $user->id, 'from' => $user->role->value, 'to' => $data['role'],
                ]);
                $user->role = UserRole::from($data['role']);
            }

            if (array_key_exists('is_active', $data) && (bool) $data['is_active'] !== $user->is_active) {
                $user->is_active = (bool) $data['is_active'];

                if (! $user->is_active) {
                    // Désactivation immédiate : tous les jetons sont révoqués.
                    $user->tokens()->delete();
                }

                Log::channel('security')->warning($user->is_active ? 'Compte réactivé' : 'Compte désactivé', [
                    'by' => $admin->id, 'user_id' => $user->id,
                ]);
            }

            $user->save();

            return $user;
        });
    }
}
