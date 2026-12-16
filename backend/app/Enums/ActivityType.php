<?php

namespace App\Enums;

enum ActivityType: string
{
    case Cleaning = 'cleaning';
    case Vaccination = 'vaccination';
    case Weighing = 'weighing';
    case Treatment = 'treatment';
    case Weaning = 'weaning';
    case Transfer = 'transfer';
    case Maintenance = 'maintenance';
    case Observation = 'observation';

    public function label(): string
    {
        return match ($this) {
            self::Cleaning => 'Nettoyage / désinfection',
            self::Vaccination => 'Vaccination',
            self::Weighing => 'Pesée',
            self::Treatment => 'Traitement',
            self::Weaning => 'Sevrage',
            self::Transfer => 'Transfert',
            self::Maintenance => 'Entretien',
            self::Observation => 'Observation',
        };
    }

    /** Catégorie de la dépense générée quand l'activité a un coût. */
    public function expenseCategory(): ExpenseCategory
    {
        return match ($this) {
            self::Vaccination, self::Treatment => ExpenseCategory::Health,
            self::Cleaning, self::Maintenance => ExpenseCategory::Maintenance,
            self::Transfer => ExpenseCategory::Transport,
            self::Weighing, self::Weaning, self::Observation => ExpenseCategory::Other,
        };
    }
}
