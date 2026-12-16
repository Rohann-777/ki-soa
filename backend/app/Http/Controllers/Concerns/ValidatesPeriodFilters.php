<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;

/**
 * Valide les filtres de période (?from=&to=) d'une liste.
 *
 * Sans cette validation, une date illisible (?from=abc) faisait échouer
 * l'analyse de la date et renvoyait une erreur 500, avec la pile d'appels
 * quand le mode débogage est actif. Elle renvoie désormais un 422 explicite.
 */
trait ValidatesPeriodFilters
{
    protected function validatePeriod(Request $request): void
    {
        $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
    }
}
