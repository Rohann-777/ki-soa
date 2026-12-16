<?php

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * Isolation SaaS : limite automatiquement toute requête Eloquent aux données
 * de l'exploitation de l'utilisateur connecté.
 *
 * - Utilisateur d'une exploitation : WHERE farm_id = son exploitation.
 * - Administrateur (farm_id nul) : WHERE farm_id IS NULL, donc aucun résultat.
 *   L'administrateur gère la plateforme (comptes, exploitations), pas les
 *   données d'élevage : on refuse par défaut ("fail closed").
 * - Sans utilisateur (console, jobs, seeders) : pas de filtre automatique ;
 *   ce code doit alors préciser lui-même l'exploitation concernée.
 *
 * Conséquence pour l'API : la liaison implicite de route ({building}) passe par
 * ce scope, donc un identifiant appartenant à une autre exploitation donne 404,
 * sans même révéler que la ressource existe.
 */
class FarmScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $user = Auth::user();

        if ($user === null) {
            return;
        }

        $builder->where($model->qualifyColumn('farm_id'), $user->farm_id);
    }
}
