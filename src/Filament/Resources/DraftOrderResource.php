<?php

declare(strict_types=1);

namespace LaravelShopifySdk\Filament\Resources;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use LaravelShopifySdk\Filament\NavigationGroup;
use LaravelShopifySdk\Filament\Support\Ui;
use LaravelShopifySdk\Models\Core\Customer;
use LaravelShopifySdk\Models\Orders\DraftOrder;
use LaravelShopifySdk\Models\Core\Store;
use LaravelShopifySdk\Filament\Concerns\HasShopifyLabels;
use LaravelShopifySdk\Filament\Concerns\HasShopifySlug;
use LaravelShopifySdk\Filament\Traits\HasShopifyPermissions;

class DraftOrderResource extends Resource
{
    use HasShopifyPermissions;
    use HasShopifyLabels;
    use HasShopifySlug;

    protected static ?string $resourceKey = 'draft_order';

    protected static ?string $model = DraftOrder::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static ?int $navigationSort = 25;

    protected static \UnitEnum|string|null $navigationGroup = NavigationGroup::Operations;

    protected static function getPermissionPrefix(): string
    {
        return 'draft_orders';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make(Ui::t('Customer'))
                    ->schema([
                        Select::make('store_id')
                            ->label(Ui::t('Store'))
                            ->options(Store::where('status', 'active')->pluck('shop_domain', 'id')->toArray())
                            ->required()
                            ->searchable(),

                        Select::make('customer_id')
                            ->label(Ui::t('Customer'))
                            ->options(function ($get) {
                                $storeId = $get('store_id');
                                if (!$storeId) {
                                    return [];
                                }
                                return Customer::where('store_id', $storeId)
                                    ->whereNotNull('email')
                                    ->pluck('email', 'id')
                                    ->toArray();
                            })
                            ->searchable()
                            ->nullable(),

                        TextInput::make('email')
                            ->label(Ui::t('Email'))
                            ->email()
                            ->nullable(),

                        TextInput::make('phone')
                            ->label(Ui::t('Phone'))
                            ->tel()
                            ->nullable(),
                    ])
                    ->columns(2),

                Section::make(Ui::t('Order Details'))
                    ->schema([
                        Textarea::make('note')
                            ->label(Ui::t('Note'))
                            ->rows(3)
                            ->columnSpanFull(),

                        Select::make('currency')
                            ->label(Ui::t('Currency'))
                            ->options([
                                'USD' => 'USD',
                                'EUR' => 'EUR',
                                'GBP' => 'GBP',
                                'CAD' => 'CAD',
                                'AUD' => 'AUD',
                            ])
                            ->default('USD'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label(Ui::t('Draft Order'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('store.shop_domain')
                    ->label(Ui::t('Store'))
                    ->visibleFrom('md')
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('customer.email')
                    ->label(Ui::t('Customer'))
                    ->visibleFrom('md')
                    ->searchable()
                    ->default(Ui::t('No customer')),

                TextColumn::make('status')
                    ->label(Ui::t('Status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'open' => Ui::t('Open'),
                        'invoice_sent' => Ui::t('Invoice Sent'),
                        'completed' => Ui::t('Completed'),
                        default => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'open' => 'warning',
                        'invoice_sent' => 'info',
                        'completed' => 'success',
                        default => 'gray',
                    }),

                TextColumn::make('line_items_count')
                    ->label(Ui::t('Items'))
                    ->visibleFrom('md')
                    ->badge(),

                TextColumn::make('total_price')
                    ->label(Ui::t('Total'))
                    ->formatStateUsing(fn ($state, $record) => \LaravelShopifySdk\Helpers\CurrencyHelper::format($state ?? 0, $record->currency ?? 'USD'))
                    ->sortable(),

                TextColumn::make('created_at')
                    ->label(Ui::t('Created'))
                    ->visibleFrom('md')
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('store_id')
                    ->label(Ui::t('Store'))
                    ->options(Store::pluck('shop_domain', 'id')->toArray()),

                SelectFilter::make('status')
                    ->label(Ui::t('Status'))
                    ->options([
                        'open' => Ui::t('Open'),
                        'invoice_sent' => Ui::t('Invoice Sent'),
                        'completed' => Ui::t('Completed'),
                    ]),
            ])
            ->actions([
                ViewAction::make(),
                EditAction::make(),
                Action::make('send_invoice')
                    ->label(Ui::t('Send Invoice'))
                    ->icon('heroicon-o-envelope')
                    ->color('info')
                    ->visible(fn (DraftOrder $record) => $record->isOpen())
                    ->requiresConfirmation(),
                Action::make('complete')
                    ->label(Ui::t('Complete'))
                    ->icon('heroicon-o-check')
                    ->color('success')
                    ->visible(fn (DraftOrder $record) => !$record->isCompleted())
                    ->requiresConfirmation(),
                DeleteAction::make(),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => \LaravelShopifySdk\Filament\Resources\DraftOrderResource\Pages\ListDraftOrders::route('/'),
            'create' => \LaravelShopifySdk\Filament\Resources\DraftOrderResource\Pages\CreateDraftOrder::route('/create'),
            'edit' => \LaravelShopifySdk\Filament\Resources\DraftOrderResource\Pages\EditDraftOrder::route('/{record}/edit'),
        ];
    }
}
