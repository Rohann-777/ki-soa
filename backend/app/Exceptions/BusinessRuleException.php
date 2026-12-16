<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Violation d'une règle métier (lot terminé, intrant qui n'est pas un aliment…).
 * Rendue en JSON avec le code 422, comme une erreur de validation.
 */
class BusinessRuleException extends RuntimeException
{
    /** Données complémentaires renvoyées au client. */
    protected array $context = [];

    public function render(): JsonResponse
    {
        return response()->json(array_merge(['message' => $this->getMessage()], $this->context), 422);
    }

    /**
     * Une règle métier refusée est un fonctionnement normal, pas une erreur
     * de l'application : on ne la consigne pas dans laravel.log.
     */
    public function report(): bool
    {
        return true;
    }
}
