<?php

declare(strict_types=1);

use Illuminate\Support\Arr;

/**
 * @return array<string, string>
 */
function analyticsLines(string $locale): array
{
    $lines = require __DIR__ . '/../../resources/lang/' . $locale . '/shopify.php';

    return Arr::dot(['analytics' => $lines['analytics'], 'pages' => $lines['pages']]);
}

/**
 * @return array<int, string>
 */
function analyticsPlaceholders(string $line): array
{
    preg_match_all('/:[a-z_]+/', $line, $found);
    sort($found[0]);

    return $found[0];
}

it('has every analytics line in every language, with the same placeholders', function (string $locale) {
    $english = analyticsLines('en');
    $other = analyticsLines($locale);

    expect(array_keys($other))->toBe(array_keys($english));

    foreach ($english as $key => $line) {
        expect($other[$key])->not->toBe('')
            ->and(analyticsPlaceholders($other[$key]))->toBe(analyticsPlaceholders($line), $key);
    }
})->with(['ka', 'ru']);

it('translates the analytics lines instead of repeating the English', function (string $locale) {
    $english = analyticsLines('en');

    foreach (analyticsLines($locale) as $key => $line) {
        expect($line)->not->toBe($english[$key], $key);
    }
})->with(['ka', 'ru']);

it('uses no analytics line the language files do not have', function () {
    $english = analyticsLines('en');
    $used = [];

    $files = array_merge(
        glob(__DIR__ . '/../../src/Filament/Widgets/*.php'),
        glob(__DIR__ . '/../../src/Filament/Pages/*.php'),
        glob(__DIR__ . '/../../resources/views/filament/pages/*.blade.php'),
        glob(__DIR__ . '/../../resources/views/filament/widgets/*.blade.php'),
    );

    foreach ($files as $file) {
        preg_match_all("/shopify::shopify\\.((?:analytics|pages)\\.[a-z0-9_.]+[a-z0-9_])'/", (string) file_get_contents($file), $found);
        $used = array_merge($used, $found[1]);
    }

    $used = array_values(array_unique($used));

    expect(count($used))->toBeGreaterThan(50);

    foreach ($used as $key) {
        expect($english)->toHaveKey($key);
    }

    foreach (['orders', 'products', 'customers', 'inventory'] as $section) {
        expect($english)->toHaveKey('analytics.sections.' . $section);
    }
});

it('leaves no analytics line unused', function () {
    $sources = '';

    foreach (array_merge(
        glob(__DIR__ . '/../../src/Filament/Widgets/*.php'),
        glob(__DIR__ . '/../../src/Filament/Pages/*.php'),
        glob(__DIR__ . '/../../resources/views/filament/pages/*.blade.php'),
        glob(__DIR__ . '/../../resources/views/filament/widgets/*.blade.php'),
    ) as $file) {
        $sources .= file_get_contents($file);
    }

    foreach (array_keys(analyticsLines('en')) as $key) {
        if (str_starts_with($key, 'analytics.sections.')) {
            continue;
        }

        expect(str_contains($sources, "shopify::shopify.{$key}'"))->toBeTrue($key);
    }
});

it('titles the page in the app language', function () {
    app()->setLocale('ka');

    $page = new \LaravelShopifySdk\Filament\Pages\Analytics();

    expect($page->getTitle())->toBe('ანალიტიკა')
        ->and(\LaravelShopifySdk\Filament\Pages\Analytics::getNavigationLabel())->toBe('ანალიტიკა');

    app()->setLocale('en');

    expect($page->getTitle())->toBe('Analytics');
});

it('labels a widget in the app language', function () {
    app()->setLocale('ka');

    $widget = new \LaravelShopifySdk\Filament\Widgets\OrderStatsWidget();
    $stats = (fn (): array => $this->getStats())->call($widget);

    expect((string) $stats[0]->getLabel())->toBe('სულ შეკვეთა')
        ->and((string) $stats[0]->getDescription())->toBe('დღეს: 0')
        ->and((string) $stats[2]->getValue())->toBe('0 შეკვეთა');
});
