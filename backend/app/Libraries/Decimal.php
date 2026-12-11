<?php

namespace App\Libraries;

/**
 * Arithmétique décimale exacte sur entiers mis à l'échelle.
 *
 * Le projet impose des NUMERIC (jamais des float). L'extension bcmath n'est
 * pas toujours disponible ; cette classe fournit les mêmes garanties en
 * travaillant sur des entiers (scale = nombre de décimales).
 */
final class Decimal
{
    public const QTY_SCALE    = 3;
    public const AMOUNT_SCALE = 2;
    public const PCT_SCALE    = 4;

    public static function scaled($value, int $scale): int
    {
        $value = trim((string) ($value ?? '0'));
        if ($value === '') {
            return 0;
        }

        $negative = str_starts_with($value, '-');
        if ($negative) {
            $value = substr($value, 1);
        }

        if (stripos($value, 'e') !== false) {
            $value = number_format((float) $value, $scale, '.', '');
        }

        $parts = explode('.', $value, 2);
        $int   = preg_replace('/\D/', '', $parts[0] ?? '0');
        $int   = $int === '' ? '0' : $int;
        $frac  = preg_replace('/\D/', '', $parts[1] ?? '');
        $frac  = $frac === '' ? '' : $frac;

        $keep  = substr($frac, 0, $scale);
        $extra = substr($frac, $scale);
        $keep  = str_pad($keep, $scale, '0');

        $scaled = (int) ($int . $keep);
        if ($extra !== '' && (int) $extra[0] >= 5) {
            $scaled++;
        }

        return $negative ? -$scaled : $scaled;
    }

    public static function str(int $scaled, int $scale, bool $trim = false): string
    {
        $negative = $scaled < 0;
        $abs      = abs($scaled);
        $digits   = str_pad((string) $abs, $scale + 1, '0', STR_PAD_LEFT);

        if ($scale > 0) {
            $int  = substr($digits, 0, -$scale);
            $frac = substr($digits, -$scale);
            $out  = $int . '.' . $frac;
            if ($trim) {
                $out = rtrim(rtrim($out, '0'), '.');
            }
        } else {
            $out = $digits;
        }

        return ($negative ? '-' : '') . $out;
    }

    public static function rescale(int $value, int $fromScale, int $toScale): int
    {
        if ($fromScale === $toScale) {
            return $value;
        }

        if ($toScale > $fromScale) {
            return $value * (10 ** ($toScale - $fromScale));
        }

        $sign    = $value < 0 ? -1 : 1;
        $abs     = abs($value);
        $divisor = 10 ** ($fromScale - $toScale);
        $q       = intdiv($abs, $divisor);
        $r       = $abs % $divisor;

        if ($r * 2 >= $divisor) {
            $q++;
        }

        return $sign * $q;
    }

    public static function add($a, $b, int $scale): string
    {
        return self::str(self::scaled($a, $scale) + self::scaled($b, $scale), $scale);
    }

    public static function sub($a, $b, int $scale): string
    {
        return self::str(self::scaled($a, $scale) - self::scaled($b, $scale), $scale);
    }

    public static function mul($a, int $aScale, $b, int $bScale, int $resultScale): string
    {
        $product = self::scaled($a, $aScale) * self::scaled($b, $bScale);

        return self::str(self::rescale($product, $aScale + $bScale, $resultScale), $resultScale);
    }

    public static function div($a, int $aScale, $b, int $bScale, int $resultScale): string
    {
        $divisor = self::scaled($b, $bScale);
        if ($divisor === 0) {
            return self::str(0, $resultScale);
        }

        $numerator = self::scaled($a, $aScale);
        $power     = $bScale + $resultScale - $aScale;
        if ($power >= 0) {
            $numerator *= 10 ** $power;
        } else {
            $numerator = self::rescale($numerator, -$power, 0);
        }

        $sign = ($numerator < 0 xor $divisor < 0) ? -1 : 1;
        $absN = abs($numerator);
        $absD = abs($divisor);
        $q    = intdiv($absN, $absD);
        $r    = $absN % $absD;

        if ($r * 2 >= $absD) {
            $q++;
        }

        return self::str($sign * $q, $resultScale);
    }

    /**
     * Applique un pourcentage exprimé en points (20 = 20 %).
     * Le diviseur 100 est appliqué sur l'entier mis à l'échelle pour éviter
     * toute perte de précision et tout dépassement d'entier.
     */
    public static function pct($value, $percent, int $valueScale = self::AMOUNT_SCALE, int $resultScale = self::AMOUNT_SCALE): string
    {
        $valueScaled   = self::scaled($value, $valueScale);
        $percentScaled = self::scaled($percent, self::PCT_SCALE);

        // Ramène 20,0000 à 0,2000 tout en conservant l'échelle PCT_SCALE.
        $fractionScaled = intdiv($percentScaled + 50, 100);

        $product = $valueScaled * $fractionScaled;

        return self::str(self::rescale($product, $valueScale + self::PCT_SCALE, $resultScale), $resultScale);
    }

    /**
     * Écart relatif en points de pourcentage (1,0000 = 1 %).
     */
    public static function pctChange($from, $to): string
    {
        $fromScaled = self::scaled($from, self::AMOUNT_SCALE);
        if ($fromScaled === 0) {
            return self::scaled($to, self::AMOUNT_SCALE) === 0 ? '0.0000' : '100.0000';
        }

        $diff    = self::scaled($to, self::AMOUNT_SCALE) - $fromScaled;
        $fraction = self::div(self::str($diff, self::AMOUNT_SCALE), self::AMOUNT_SCALE, (string) $from, self::AMOUNT_SCALE, self::PCT_SCALE);

        return self::mul($fraction, self::PCT_SCALE, '100', 0, self::PCT_SCALE);
    }

    public static function compare($a, $b, int $scale = self::AMOUNT_SCALE): int
    {
        return self::scaled($a, $scale) <=> self::scaled($b, $scale);
    }

    public static function max($a, $b, int $scale = self::AMOUNT_SCALE): string
    {
        return self::compare($a, $b, $scale) >= 0 ? (string) $a : (string) $b;
    }

    public static function min($a, $b, int $scale = self::AMOUNT_SCALE): string
    {
        return self::compare($a, $b, $scale) <= 0 ? (string) $a : (string) $b;
    }

    public static function isNegative($value, int $scale = self::AMOUNT_SCALE): bool
    {
        return self::scaled($value, $scale) < 0;
    }

    public static function isZero($value, int $scale = self::AMOUNT_SCALE): bool
    {
        return self::scaled($value, $scale) === 0;
    }

    public static function abs($value, int $scale = self::AMOUNT_SCALE): string
    {
        return self::str(abs(self::scaled($value, $scale)), $scale);
    }
}
