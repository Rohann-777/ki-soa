<?php

namespace Tests\Unit;

use App\Support\Decimal;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DecimalTest extends TestCase
{
    public static function valeurs(): array
    {
        return [
            'entier' => [500, '500.000'],
            'chaîne courte' => ['12.5', '12.500'],
            'flottant imprécis' => [0.1 + 0.2, '0.300'],
            'arrondi supérieur' => ['1.2345', '1.235'],
            'arrondi inférieur' => ['1.2344', '1.234'],
            'négatif' => ['-12.3456', '-12.346'],
            'zéro négatif' => ['-0.0001', '0.000'],
        ];
    }

    #[DataProvider('valeurs')]
    public function test_normalise_une_valeur(int|float|string $entree, string $attendu): void
    {
        $this->assertSame($attendu, Decimal::normalize($entree));
    }

    public function test_respecte_le_nombre_de_decimales_demande(): void
    {
        $this->assertSame('2500.50', Decimal::normalize('2500.499', 2));
    }

    public function test_null_reste_null(): void
    {
        $this->assertNull(Decimal::normalize(null));
    }

    public function test_refuse_une_valeur_non_numerique(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Decimal::normalize('1e3');
    }
}
