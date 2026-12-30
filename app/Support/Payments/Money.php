<?php

namespace App\Support\Payments;

class Money
{
    /**
     * Currencies that do not use a minor unit.
     *
     * @var array<int, string>
     */
    public const ZERO_DECIMAL = ['BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'];

    /** @var array<string, string> */
    public const SYMBOLS = [
        'USD' => '$', 'EUR' => '€', 'GBP' => '£', 'INR' => '₹', 'BDT' => '৳',
        'NGN' => '₦', 'GHS' => '₵', 'ZAR' => 'R', 'KES' => 'KSh', 'JPY' => '¥',
        'CAD' => 'CA$', 'AUD' => 'A$', 'SGD' => 'S$',
    ];

    public static function decimals(string $currency): int
    {
        return in_array(strtoupper($currency), self::ZERO_DECIMAL, true) ? 0 : 2;
    }

    public static function factor(string $currency): int
    {
        return 10 ** self::decimals($currency);
    }

    public static function toMinor(float|int|string $major, string $currency): int
    {
        return (int) round(((float) $major) * self::factor($currency));
    }

    public static function toDecimal(int $minor, string $currency): string
    {
        $decimals = self::decimals($currency);

        return number_format($minor / self::factor($currency), $decimals, '.', '');
    }

    public static function format(int $minor, string $currency): string
    {
        $currency = strtoupper($currency);
        $decimals = self::decimals($currency);
        $amount = number_format($minor / self::factor($currency), $decimals);
        $symbol = self::SYMBOLS[$currency] ?? null;

        return $symbol !== null ? $symbol.$amount : $amount.' '.$currency;
    }

    /**
     * Convert an amount from a base currency to a gateway charge currency using
     * an administrator-supplied rate (1 unit of base currency = rate units of target).
     */
    public static function convert(int $baseMinor, string $baseCurrency, string $targetCurrency, float|string $rate): int
    {
        $baseCurrency = strtoupper($baseCurrency);
        $targetCurrency = strtoupper($targetCurrency);
        $rate = (float) $rate;

        if ($rate <= 0) {
            $rate = 1.0;
        }

        if ($baseCurrency === $targetCurrency) {
            return $baseMinor;
        }

        $major = ($baseMinor / self::factor($baseCurrency)) * $rate;

        return (int) round($major * self::factor($targetCurrency));
    }

    /**
     * Compare a decimal gateway amount against our minor-unit amount.
     */
    public static function matches(int $minor, string|int|float $gatewayAmount, string $currency): bool
    {
        return self::toMinor($gatewayAmount, $currency) === $minor;
    }
}
