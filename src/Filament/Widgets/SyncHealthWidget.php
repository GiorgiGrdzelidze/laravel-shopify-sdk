<?php

declare(strict_types=1);

namespace LaravelShopifySdk\Filament\Widgets;

use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use LaravelShopifySdk\Filament\Support\Ui;
use LaravelShopifySdk\Models\Core\Store;
use LaravelShopifySdk\Models\Sync\SyncRun;

class SyncHealthWidget extends BaseWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $pollingInterval = '60s';

    public function table(Table $table): Table
    {
        return $table
            ->heading(Ui::t('Sync Health'))
            ->query(
                SyncRun::query()
                    ->select('shopify_sync_runs.*')
                    ->join(
                        \DB::raw('(SELECT store_id, entity, MAX(id) as max_id FROM ' . config('shopify.tables.sync_runs', 'shopify_sync_runs') . ' GROUP BY store_id, entity) as latest'),
                        function ($join) {
                            $join->on('shopify_sync_runs.id', '=', 'latest.max_id');
                        }
                    )
                    ->with('store')
            )
            ->columns([
                Tables\Columns\TextColumn::make('store.shop_domain')
                    ->label(Ui::t('Store'))
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('entity')
                    ->label(Ui::t('Entity'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'products' => Ui::t('Products'),
                        'orders' => Ui::t('Orders'),
                        'customers' => Ui::t('Customers'),
                        'inventory' => Ui::t('Inventory'),
                        'collections' => Ui::t('Collections'),
                        'draft_orders' => Ui::t('Draft Orders'),
                        'discounts' => Ui::t('Discounts'),
                        'metafields' => Ui::t('Metafields'),
                        'fulfillments' => Ui::t('Fulfillments'),
                        default => ucfirst($state),
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'products' => 'info',
                        'orders' => 'warning',
                        'customers' => 'success',
                        'inventory' => 'gray',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('status')
                    ->label(Ui::t('Status'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match ($state ?? 'completed') {
                        'completed' => Ui::t('Completed'),
                        'running' => Ui::t('Running'),
                        'failed' => Ui::t('Failed'),
                        default => ucfirst($state),
                    })
                    ->color(fn (?string $state): string => match ($state) {
                        'running' => 'warning',
                        'failed' => 'danger',
                        default => 'success',
                    }),
                Tables\Columns\TextColumn::make('counts')
                    ->label(Ui::t('Records'))
                    ->state(function (SyncRun $record): string {
                        $counts = $record->counts;

                        if (empty($counts) || ! is_array($counts)) {
                            return '—';
                        }

                        return collect($counts)
                            ->map(fn ($count, $key) => self::countLabel((string) $key, $count))
                            ->join(', ');
                    }),
                Tables\Columns\TextColumn::make('duration_ms')
                    ->label(Ui::t('Duration'))
                    ->formatStateUsing(function ($state) {
                        if (empty($state)) {
                            return '—';
                        }
                        if ($state < 1000) {
                            return $state . Ui::t('ms');
                        }
                        $seconds = round($state / 1000, 1);
                        if ($seconds < 60) {
                            return $seconds . Ui::t('s');
                        }
                        $minutes = round($seconds / 60, 1);
                        return $minutes . Ui::t('m');
                    })
                    ->alignEnd(),
                Tables\Columns\TextColumn::make('errors')
                    ->label(Ui::t('Errors'))
                    ->state(fn (SyncRun $record): string => self::errorCount($record) === 0
                        ? '✓'
                        : Ui::t(':count error(s)', ['count' => self::errorCount($record)]))
                    ->color(fn (SyncRun $record): string => self::errorCount($record) === 0 ? 'success' : 'danger')
                    ->badge(),
                Tables\Columns\TextColumn::make('finished_at')
                    ->label(Ui::t('Last Sync'))
                    ->dateTime()
                    ->sortable()
                    ->description(fn (SyncRun $record) => $record->finished_at?->diffForHumans()),
            ])
            ->defaultSort('finished_at', 'desc')
            ->paginated(false);
    }

    protected static function countLabel(string $key, mixed $count): string
    {
        $one = $count === 1;
        $replace = ['count' => $count];

        return match ($key) {
            'products' => $one ? Ui::t(':count product', $replace) : Ui::t(':count products', $replace),
            'variants' => $one ? Ui::t(':count variant', $replace) : Ui::t(':count variants', $replace),
            'orders' => $one ? Ui::t(':count order', $replace) : Ui::t(':count orders', $replace),
            'line_items' => $one ? Ui::t(':count line item', $replace) : Ui::t(':count line items', $replace),
            'customers' => $one ? Ui::t(':count customer', $replace) : Ui::t(':count customers', $replace),
            'locations' => $one ? Ui::t(':count location', $replace) : Ui::t(':count locations', $replace),
            'inventory_levels' => $one ? Ui::t(':count inventory level', $replace) : Ui::t(':count inventory levels', $replace),
            'total' => Ui::t(':count total', $replace),
            'created' => Ui::t(':count created', $replace),
            'updated' => Ui::t(':count updated', $replace),
            'codes' => Ui::t(':count codes', $replace),
            default => "{$count} " . str($key)->singular()->when(! $one, fn ($s) => $s->plural()),
        };
    }

    protected static function errorCount(SyncRun $record): int
    {
        $errors = $record->errors;

        return is_array($errors) ? count($errors) : (int) filled($errors);
    }

    public static function canView(): bool
    {
        return config('shopify.filament.widgets.sync_health', true);
    }
}
