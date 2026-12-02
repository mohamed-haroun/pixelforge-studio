<?php

namespace App\Support;

/**
 * Money is stored as integer nanodollars (1 USD = 1_000_000_000 nano).
 *
 * Pixelforge reports every amount as an exact decimal string with nine decimal
 * places, so nanodollars are the finest unit it can express and integer maths on
 * them never drifts the way floats do.
 */
final class Money
{
    public const NANO_PER_USD = 1_000_000_000;

    /** Default markup applied to Pixelforge's cost: 25%. */
    public const DEFAULT_MARKUP_BASIS_POINTS = 2500;

    public static function fromUsdString(string $usd): int
    {
        $usd = trim($usd);
        $negative = str_starts_with($usd, '-');
        $usd = ltrim($usd, '+-');

        [$whole, $fraction] = array_pad(explode('.', $usd, 2), 2, '');
        $fraction = str_pad(substr($fraction, 0, 9), 9, '0');

        $nano = (int) $whole * self::NANO_PER_USD + (int) $fraction;

        return $negative ? -$nano : $nano;
    }

    public static function toUsdString(int $nano): string
    {
        $negative = $nano < 0;
        $abs = abs($nano);

        return sprintf(
            '%s%d.%09d',
            $negative ? '-' : '',
            intdiv($abs, self::NANO_PER_USD),
            $abs % self::NANO_PER_USD,
        );
    }

    /**
     * Human display: exact, but without the trailing zero padding.
     */
    public static function format(int $nano, int $minDecimals = 2): string
    {
        $negative = $nano < 0;
        $abs = abs($nano);

        $whole = intdiv($abs, self::NANO_PER_USD);
        $fraction = rtrim(str_pad((string) ($abs % self::NANO_PER_USD), 9, '0', STR_PAD_LEFT), '0');
        $fraction = str_pad($fraction, $minDecimals, '0');

        return sprintf(
            '%s$%s%s',
            $negative ? '-' : '',
            number_format($whole),
            $fraction === '' ? '' : '.'.$fraction,
        );
    }

    /**
     * Apply the user-facing markup to a provider cost, rounded half up to the
     * nearest nanodollar so the result stays an exact integer amount.
     */
    public static function withMarkup(int $costNano, int $basisPoints = self::DEFAULT_MARKUP_BASIS_POINTS): int
    {
        $numerator = $costNano * (10_000 + $basisPoints);

        return intdiv($numerator + 5_000, 10_000);
    }
}
