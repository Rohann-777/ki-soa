<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Calculs décimaux exacts (extension bcmath) pour les quantités et montants.
 *
 * Les nombres flottants de PHP sont approximatifs (0.1 + 0.2 = 0.30000000000000004).
 * Pour un stock et pour un sceau cryptographique, il faut une représentation
 * exacte et unique : "12.500" doit toujours s'écrire "12.500", jamais "12.5".
 */
final class Decimal
{
    /**
     * Convertit une valeur en chaîne décimale arrondie (au plus proche) à $scale décimales.
     */
    public static function normalize(int|float|string|null $value, int $scale = 3): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $string = is_float($value)
            ? sprintf('%.'.($scale + 3).'F', $value)
            : trim((string) $value);

        if (! preg_match('/^-?\d+(\.\d+)?$/', $string)) {
            throw new InvalidArgumentException("Valeur décimale invalide : « {$string} ».");
        }

        $half = '0.'.str_repeat('0', $scale).'5';
        $rounded = str_starts_with($string, '-')
            ? bcsub($string, $half, $scale)
            : bcadd($string, $half, $scale);

        // Évite un "-0.000".
        return bccomp($rounded, '0', $scale) === 0 ? bcadd('0', '0', $scale) : $rounded;
    }

    /** Formatage français pour les messages : 1 250,5 → "1 250,500". */
    public static function format(string $value, int $scale = 3): string
    {
        return number_format((float) $value, $scale, ',', ' ');
    }
}
