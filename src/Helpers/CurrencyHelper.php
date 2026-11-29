<?php

declare(strict_types=1);

namespace LaravelShopifySdk\Helpers;

class CurrencyHelper
{
    /** Currencies whose sign is written after the amount. */
    private const SUFFIX = ['GEL', 'PLN', 'CZK', 'SEK', 'NOK', 'DKK', 'HUF', 'RON', 'BGN', 'HRK', 'RSD', 'UAH', 'BYN', 'AMD', 'AZN', 'KZT', 'RUB'];

    /** Currencies that have no minor unit, and those that have three decimals. */
    private const NO_DECIMALS = ['BIF', 'CLP', 'DJF', 'GNF', 'ISK', 'JPY', 'KMF', 'KRW', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'];

    private const THREE_DECIMALS = ['BHD', 'IQD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND'];

    private const SYMBOLS = [
        'USD' => '$', 'EUR' => '€', 'GBP' => '£', 'GEL' => '₾', 'JPY' => '¥', 'CNY' => '¥', 'RUB' => '₽', 'INR' => '₹',
        'KRW' => '₩', 'TRY' => '₺', 'BRL' => 'R$', 'CAD' => 'C$', 'AUD' => 'A$', 'NZD' => 'NZ$', 'HKD' => 'HK$', 'SGD' => 'S$',
        'MXN' => 'MX$', 'PLN' => 'zł', 'CZK' => 'Kč', 'SEK' => 'kr', 'NOK' => 'kr', 'DKK' => 'kr', 'HUF' => 'Ft', 'RON' => 'lei',
        'BGN' => 'лв', 'UAH' => '₴', 'BYN' => 'Br', 'AMD' => '֏', 'AZN' => '₼', 'KZT' => '₸', 'ILS' => '₪', 'THB' => '฿',
        'VND' => '₫', 'PHP' => '₱', 'NGN' => '₦', 'ZAR' => 'R',
    ];

    /**
     * An amount in its currency: the sign where that currency writes it, and as many decimals as the
     * currency has. A currency without a sign of its own is named by its code after the amount.
     */
    public static function format(float|int|string $amount, string $currency = 'USD'): string
    {
        $currency = self::code($currency);
        $formatted = number_format((float) $amount, self::decimals($currency));
        $symbol = self::getSymbol($currency);

        if ($symbol === $currency) {
            return $formatted . ' ' . $currency;
        }

        return self::isSymbolSuffix($currency) ? $formatted . ' ' . $symbol : $symbol . $formatted;
    }

    /**
     * Get currency symbol for a currency code; the code itself when the currency has none.
     */
    public static function getSymbol(string $currency): string
    {
        $currency = self::code($currency);

        return self::SYMBOLS[$currency] ?? $currency;
    }

    /**
     * Check if currency symbol should be placed after the amount.
     */
    public static function isSymbolSuffix(string $currency): bool
    {
        $currency = self::code($currency);

        return in_array($currency, self::SUFFIX, true) || ! isset(self::SYMBOLS[$currency]);
    }

    /**
     * How many decimals an amount in this currency has.
     */
    public static function decimals(string $currency): int
    {
        $currency = self::code($currency);

        return match (true) {
            in_array($currency, self::NO_DECIMALS, true) => 0,
            in_array($currency, self::THREE_DECIMALS, true) => 3,
            default => 2,
        };
    }

    private static function code(string $currency): string
    {
        $currency = strtoupper(trim($currency));

        return $currency === '' ? 'USD' : $currency;
    }
}
