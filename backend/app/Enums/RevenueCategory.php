<?php

namespace App\Enums;

enum RevenueCategory: string
{
    case PigSale = 'pig_sale';
    case PigletSale = 'piglet_sale';
    case BreederSale = 'breeder_sale';
    case ManureSale = 'manure_sale';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::PigSale => 'Vente de porcs charcutiers',
            self::PigletSale => 'Vente de porcelets',
            self::BreederSale => 'Vente de reproducteurs',
            self::ManureSale => 'Vente de fumier / lisier',
            self::Other => 'Autre',
        };
    }
}
