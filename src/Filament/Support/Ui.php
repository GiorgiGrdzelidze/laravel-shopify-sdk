<?php

declare(strict_types=1);

namespace LaravelShopifySdk\Filament\Support;

/**
 * The panel's texts, keyed by their English wording
 * (`resources/lang/{locale}/ui.php`).
 */
final class Ui
{
    /**
     * @var array<string, array<string, mixed>>
     */
    private static array $lines = [];

    /**
     * @param  array<string, string|int|float|null>  $replace
     */
    public static function t(string $text, array $replace = []): string
    {
        $line = self::lines((string) app()->getLocale())[$text] ?? null;

        if (! is_string($line) || $line === '') {
            $line = $text;
        }

        if ($replace === []) {
            return $line;
        }

        $pairs = [];
        foreach ($replace as $key => $value) {
            $pairs[':' . $key] = (string) $value;
        }

        return strtr($line, $pairs);
    }

    /**
     * The texts of one language alone: a language without a file reads
     * English, whatever the app's fallback language is.
     *
     * @return array<string, mixed>
     */
    private static function lines(string $locale): array
    {
        return self::$lines[$locale] ??= app('translator')->getLoader()->load($locale, 'ui', 'shopify');
    }
}
