<?php

namespace App\Enums;

enum BatchStatus: string
{
    case Planned = 'planned';
    case Active = 'active';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Planned => 'Planifié',
            self::Active => 'En cours',
            self::Completed => 'Terminé',
            self::Cancelled => 'Annulé',
        };
    }

    /**
     * Cycle de vie d'un lot :
     *   planifié → en cours → terminé
     *   planifié → annulé
     */
    public function canTransitionTo(self $next): bool
    {
        return match ($this) {
            self::Planned => in_array($next, [self::Active, self::Cancelled], true),
            self::Active => $next === self::Completed,
            self::Completed, self::Cancelled => false,
        };
    }

    /** Lots qui occupent (ou vont occuper) des places dans un bâtiment. */
    public static function occupying(): array
    {
        return [self::Planned, self::Active];
    }
}
