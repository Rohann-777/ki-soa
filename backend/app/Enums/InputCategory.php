<?php

namespace App\Enums;

enum InputCategory: string
{
    case Feed = 'feed';
    case Medicine = 'medicine';
    case Veterinary = 'veterinary';
    case Disinfectant = 'disinfectant';
    case Fuel = 'fuel';
    case Consumable = 'consumable';

    public function label(): string
    {
        return match ($this) {
            self::Feed => 'Aliment',
            self::Medicine => 'Médicament',
            self::Veterinary => 'Produit vétérinaire',
            self::Disinfectant => 'Désinfectant',
            self::Fuel => 'Carburant',
            self::Consumable => 'Consommable',
        };
    }

    /** Catégorie de la dépense créée lors de l'achat de cet intrant. */
    public function expenseCategory(): ExpenseCategory
    {
        return match ($this) {
            self::Feed => ExpenseCategory::Feed,
            self::Medicine, self::Veterinary, self::Disinfectant => ExpenseCategory::Health,
            self::Fuel => ExpenseCategory::Energy,
            self::Consumable => ExpenseCategory::Other,
        };
    }
}
