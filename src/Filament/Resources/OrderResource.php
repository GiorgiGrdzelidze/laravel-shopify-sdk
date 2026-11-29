<?php

declare(strict_types=1);

namespace LaravelShopifySdk\Filament\Resources;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use LaravelShopifySdk\Filament\NavigationGroup;
use LaravelShopifySdk\Filament\NavigationIcon;
use LaravelShopifySdk\Filament\Resources\OrderResource\Pages;
use LaravelShopifySdk\Filament\Support\Ui;
use LaravelShopifySdk\Filament\Traits\HasShopifyPermissions;
use LaravelShopifySdk\Models\Orders\Order;
use LaravelShopifySdk\Models\Core\Store;
use LaravelShopifySdk\Filament\Concerns\HasShopifyLabels;
use LaravelShopifySdk\Filament\Concerns\HasShopifySlug;
use BackedEnum;

class OrderResource extends Resource
{
    use HasShopifyPermissions;
    use HasShopifyLabels;
    use HasShopifySlug;

    protected static ?string $resourceKey = 'order';

    protected static ?string $model = Order::class;

    protected static string|\BackedEnum|null $navigationIcon = NavigationIcon::OutlinedShoppingCart;

    protected static \UnitEnum|string|null $navigationGroup = NavigationGroup::Shopify;

    protected static ?int $navigationSort = 3;

    protected static function getPermissionPrefix(): string
    {
        return 'orders';
    }

    public static function form(Schema $schema): Schema
    {
        $isSandboxMode = config('shopify.filament.testing_crud_enabled', false);

        return $schema
            ->components([
                Section::make(Ui::t('Sandbox Mode'))
                    ->schema([
                        Placeholder::make('sandbox_warning')
                            ->label(Ui::t('Sandbox Mode'))
                            ->hiddenLabel()
                            ->content(Ui::t('⚠️ SANDBOX MODE: Changes here are local only and do NOT sync to Shopify.')),
                    ])
                    ->icon('heroicon-o-exclamation-triangle')
                    ->iconColor('warning')
                    ->visible($isSandboxMode)
                    ->columnSpanFull(),

                Section::make(Ui::t('Order Details'))
                    ->description(Ui::t('Basic order information'))
                    ->icon('heroicon-o-shopping-cart')
                    ->schema([
                        Select::make('store_id')
                            ->label(Ui::t('Store'))
                            ->relationship('store', 'shop_domain')
                            ->required()
                            ->searchable()
                            ->preload()
                            ->native(false)
                            ->visible($isSandboxMode)
                            ->columnSpanFull(),
                        TextInput::make('name')
                            ->label(Ui::t('Order Name'))
                            ->required()
                            ->maxLength(255)
                            ->prefixIcon('heroicon-o-document-text')
                            ->columnSpan(['default' => 'full', 'md' => 2]),
                        TextInput::make('order_number')
                            ->label(Ui::t('Order Number'))
                            ->maxLength(255)
                            ->prefixIcon('heroicon-o-hashtag')
                            ->columnSpan(['default' => 'full', 'md' => 2]),
                        TextInput::make('email')
                            ->label(Ui::t('Email'))
                            ->email()
                            ->maxLength(255)
                            ->prefixIcon('heroicon-o-envelope')
                            ->columnSpan(['default' => 'full', 'md' => 2]),
                        TextInput::make('total_price')
                            ->label(Ui::t('Total Price'))
                            ->numeric()
                            ->prefix(fn ($record) => $record?->currency ?: ($record?->store?->currency ?? 'USD'))
                            ->columnSpan(['default' => 'full', 'md' => 1]),
                        TextInput::make('currency')
                            ->label(Ui::t('Currency'))
                            ->maxLength(10)
                            ->default('USD')
                            ->columnSpan(['default' => 'full', 'md' => 1]),
                    ])
                    ->columns(['default' => 1, 'md' => 4])
                    ->columnSpanFull(),

                Section::make(Ui::t('Order Status'))
                    ->description(Ui::t('Payment and fulfillment status'))
                    ->icon('heroicon-o-clipboard-document-check')
                    ->schema([
                        Select::make('financial_status')
                            ->label(Ui::t('Payment Status'))
                            ->options([
                                'PENDING' => Ui::t('Pending'),
                                'AUTHORIZED' => Ui::t('Authorized'),
                                'PAID' => Ui::t('Paid'),
                                'PARTIALLY_PAID' => Ui::t('Partially Paid'),
                                'REFUNDED' => Ui::t('Refunded'),
                                'VOIDED' => Ui::t('Voided'),
                                'PARTIALLY_REFUNDED' => Ui::t('Partially Refunded'),
                            ])
                            ->native(false)
                            ->columnSpan(['default' => 'full', 'md' => 1]),
                        Select::make('fulfillment_status')
                            ->label(Ui::t('Fulfillment Status'))
                            ->options([
                                'FULFILLED' => Ui::t('Fulfilled'),
                                'PARTIAL' => Ui::t('Partial'),
                                'UNFULFILLED' => Ui::t('Unfulfilled'),
                            ])
                            ->native(false)
                            ->columnSpan(['default' => 'full', 'md' => 1]),
                    ])
                    ->columns(['default' => 1, 'md' => 2])
                    ->columnSpanFull(),

                Section::make(Ui::t('Raw Data'))
                    ->description(Ui::t('JSON payload from Shopify'))
                    ->icon('heroicon-o-code-bracket')
                    ->schema([
                        Textarea::make('payload')
                            ->label(Ui::t('JSON Payload'))
                            ->rows(12)
                            ->columnSpanFull()
                            ->formatStateUsing(fn ($state) => is_array($state) ? json_encode($state, JSON_PRETTY_PRINT) : $state)
                            ->dehydrateStateUsing(fn ($state) => is_string($state) ? json_decode($state, true) : $state),
                    ])
                    ->collapsed()
                    ->collapsible()
                    ->visible($isSandboxMode)
                    ->columnSpanFull(),
            ]);
    }

    /**
     * The page already shows a single store (by its tabs): naming the store on every row adds nothing.
     */
    protected static function showsOneStore(mixed $livewire): bool
    {
        return is_object($livewire) && method_exists($livewire, 'shownStoreId') && $livewire->shownStoreId() !== null;
    }

    public static function table(Table $table): Table
    {
        $isSandboxMode = config('shopify.filament.testing_crud_enabled', false);

        return $table
            ->header(view('shopify::filament.components.order-summary-header'))
            ->columns([
                Tables\Columns\TextColumn::make('order_number')
                    ->label(Ui::t('Order #'))
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->copyable(),
                Tables\Columns\TextColumn::make('store.shop_domain')
                    ->label(Ui::t('Store'))
                    ->visibleFrom('md')
                    ->searchable()
                    ->sortable()
                    ->toggleable()
                    ->visible(fn ($livewire) => Store::count() > 1 && ! self::showsOneStore($livewire)),
                Tables\Columns\TextColumn::make('name')
                    ->label(Ui::t('Name'))
                    ->visibleFrom('md')
                    ->searchable()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->copyable(),
                Tables\Columns\TextColumn::make('email')
                    ->label(Ui::t('Email'))
                    ->visibleFrom('md')
                    ->searchable()
                    ->sortable()
                    ->icon('heroicon-m-envelope')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('total_price')
                    ->label(Ui::t('Total price'))
                    ->formatStateUsing(fn ($state, Order $record) => \LaravelShopifySdk\Helpers\CurrencyHelper::format($state ?? 0, $record->currency ?: ($record->store?->currency ?? 'USD')))
                    ->sortable()
                    ->weight('semibold'),
                Tables\Columns\TextColumn::make('financial_status')
                    ->label(Ui::t('Financial status'))
                    ->badge()
                    ->formatStateUsing(fn ($state) => self::financialStatusLabel($state))
                    ->color(fn ($state): string => match (strtoupper($state ?? '')) {
                        'PAID' => 'success',
                        'PENDING', 'AUTHORIZED', 'PARTIALLY_PAID' => 'warning',
                        'REFUNDED', 'VOIDED', 'PARTIALLY_REFUNDED' => 'danger',
                        default => 'gray',
                    })
                    ->sortable(),
                Tables\Columns\TextColumn::make('fulfillment_status')
                    ->label(Ui::t('Fulfillment status'))
                    ->visibleFrom('md')
                    ->badge()
                    ->formatStateUsing(fn ($state) => self::fulfillmentStatusLabel($state))
                    ->color(fn ($state): string => match (strtoupper($state ?? '')) {
                        'FULFILLED' => 'success',
                        'PARTIAL' => 'warning',
                        'UNFULFILLED' => 'danger',
                        default => 'gray',
                    })
                    ->sortable(),
                Tables\Columns\TextColumn::make('line_items_count')
                    ->counts('lineItems')
                    ->label(Ui::t('Items'))
                    ->visibleFrom('md')
                    ->sortable(),
                Tables\Columns\TextColumn::make('processed_at')
                    ->label(Ui::t('Processed at'))
                    ->visibleFrom('md')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('created_at')
                    ->label(Ui::t('Created at'))
                    ->visibleFrom('md')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('store_id')
                    ->label(Ui::t('Store'))
                    ->relationship('store', 'shop_domain')
                    ->searchable()
                    ->preload()
                    ->visible(fn ($livewire) => Store::count() > 1 && ! self::showsOneStore($livewire)),
                Tables\Filters\SelectFilter::make('financial_status')
                    ->label(Ui::t('Financial status'))
                    ->options([
                        'PENDING' => Ui::t('Pending'),
                        'AUTHORIZED' => Ui::t('Authorized'),
                        'PAID' => Ui::t('Paid'),
                        'PARTIALLY_PAID' => Ui::t('Partially Paid'),
                        'REFUNDED' => Ui::t('Refunded'),
                        'VOIDED' => Ui::t('Voided'),
                        'PARTIALLY_REFUNDED' => Ui::t('Partially Refunded'),
                    ])
                    ->multiple(),
                Tables\Filters\SelectFilter::make('fulfillment_status')
                    ->label(Ui::t('Fulfillment status'))
                    ->options([
                        'FULFILLED' => Ui::t('Fulfilled'),
                        'PARTIAL' => Ui::t('Partial'),
                        'UNFULFILLED' => Ui::t('Unfulfilled'),
                    ])
                    ->multiple(),
                Tables\Filters\Filter::make('processed_at')
                    ->label(Ui::t('Processed at'))
                    ->form([
                        DatePicker::make('processed_from')
                            ->label(Ui::t('From')),
                        DatePicker::make('processed_until')
                            ->label(Ui::t('Until')),
                    ])
                    ->columns(2)
                    ->query(function ($query, array $data) {
                        return $query
                            ->when($data['processed_from'], fn ($q, $date) => $q->whereDate('processed_at', '>=', $date))
                            ->when($data['processed_until'], fn ($q, $date) => $q->whereDate('processed_at', '<=', $date));
                    }),
            ])
            ->actions([
                ViewAction::make(),
                EditAction::make()
                    ->visible($isSandboxMode),
                DeleteAction::make()
                    ->visible($isSandboxMode),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->visible($isSandboxMode),
                ]),
            ])
            ->defaultSort('processed_at', 'desc');
    }

    public static function financialStatusLabel(?string $status): string
    {
        return match (strtoupper($status ?? '')) {
            'PENDING' => Ui::t('Pending'),
            'AUTHORIZED' => Ui::t('Authorized'),
            'PAID' => Ui::t('Paid'),
            'PARTIALLY_PAID' => Ui::t('Partially paid'),
            'REFUNDED' => Ui::t('Refunded'),
            'VOIDED' => Ui::t('Voided'),
            'PARTIALLY_REFUNDED' => Ui::t('Partially refunded'),
            'EXPIRED' => Ui::t('Expired'),
            default => ucfirst(strtolower(str_replace('_', ' ', $status ?? ''))),
        };
    }

    public static function fulfillmentStatusLabel(?string $status): string
    {
        return match (strtoupper($status ?? '')) {
            'FULFILLED' => Ui::t('Fulfilled'),
            'PARTIAL' => Ui::t('Partial'),
            'UNFULFILLED' => Ui::t('Unfulfilled'),
            'PARTIALLY_FULFILLED' => Ui::t('Partially fulfilled'),
            'IN_PROGRESS' => Ui::t('In progress'),
            'ON_HOLD' => Ui::t('On hold'),
            'OPEN' => Ui::t('Open'),
            'SCHEDULED' => Ui::t('Scheduled'),
            'PENDING_FULFILLMENT' => Ui::t('Pending fulfillment'),
            'RESTOCKED' => Ui::t('Restocked'),
            'REQUEST_DECLINED' => Ui::t('Request declined'),
            default => ucfirst(strtolower(str_replace('_', ' ', $status ?? ''))),
        };
    }

    public static function getRelations(): array
    {
        return [
            OrderResource\RelationManagers\LineItemsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        $isSandboxMode = config('shopify.filament.testing_crud_enabled', false);

        $pages = [
            'index' => Pages\ListOrders::route('/'),
            'view' => Pages\ViewOrder::route('/{record}'),
        ];

        if ($isSandboxMode) {
            $pages['create'] = Pages\CreateOrder::route('/create');
            $pages['edit'] = Pages\EditOrder::route('/{record}/edit');
        }

        return $pages;
    }
}
