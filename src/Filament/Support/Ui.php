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
     * A grey square for a record without an image, drawn in the page itself.
     */
    public static function noImage(): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode(
            '<svg xmlns="http://www.w3.org/2000/svg" width="120" height="120" viewBox="0 0 120 120">'
            .'<rect width="120" height="120" fill="#e5e7eb"/>'
            .'<path d="M38 80l16-20 12 14 8-10 12 16z" fill="#9ca3af"/><circle cx="48" cy="46" r="7" fill="#9ca3af"/>'
            .'</svg>'
        );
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
