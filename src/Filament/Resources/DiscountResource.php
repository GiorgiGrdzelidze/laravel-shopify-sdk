<?php

declare(strict_types=1);

namespace LaravelShopifySdk\Filament\Resources;

use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use LaravelShopifySdk\Filament\NavigationGroup;
use LaravelShopifySdk\Filament\Support\Ui;
use LaravelShopifySdk\Models\Marketing\Discount;
use LaravelShopifySdk\Models\Core\Store;
use LaravelShopifySdk\Filament\Concerns\HasShopifyLabels;
use LaravelShopifySdk\Filament\Concerns\HasShopifySlug;
use LaravelShopifySdk\Filament\Traits\HasShopifyPermissions;

class DiscountResource extends Resource
{
    use HasShopifyPermissions;
    use HasShopifyLabels;
    use HasShopifySlug;

    protected static ?string $resourceKey = 'discount';

    protected static ?string $model = Discount::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-tag';

    protected static ?int $navigationSort = 35;

    protected static \UnitEnum|string|null $navigationGroup = NavigationGroup::Marketing;

    protected static function getPermissionPrefix(): string
    {
        return 'discounts';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make(Ui::t('Discount Details'))
                    ->schema([
                        Select::make('store_id')
                            ->label(Ui::t('Store'))
                            ->options(Store::pluck('shop_domain', 'id')->toArray())
                            ->required()
                            ->searchable()
                            ->columnSpanFull(),

                        TextInput::make('title')
                            ->label(Ui::t('Title'))
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),

                        Select::make('value_type')
                            ->label(Ui::t('Discount Type'))
                            ->options([
                                'percentage' => Ui::t('Percentage'),
                                'fixed_amount' => Ui::t('Fixed Amount'),
                            ])
                            ->required(),

                        TextInput::make('value')
                            ->label(Ui::t('Value'))
                            ->numeric()
                            ->required()
                            ->suffix(fn ($get) => $get('value_type') === 'percentage' ? '%' : '$'),

                        Select::make('target_type')
                            ->label(Ui::t('Applies To'))
                            ->options([
                                'line_item' => Ui::t('Line Items'),
                                'shipping_line' => Ui::t('Shipping'),
                            ])
                            ->default('line_item')
                            ->required(),

                        Select::make('target_selection')
                            ->label(Ui::t('Target Selection'))
                            ->options([
                                'all' => Ui::t('All Items'),
                                'entitled' => Ui::t('Specific Items'),
                            ])
                            ->default('all')
                            ->required(),

                        Select::make('customer_selection')
                            ->label(Ui::t('Customer Eligibility'))
                            ->options([
                                'all' => Ui::t('All Customers'),
                                'prerequisite' => Ui::t('Specific Customers'),
                            ])
                            ->default('all')
                            ->required(),

                        Select::make('allocation_method')
                            ->label(Ui::t('Allocation Method'))
                            ->options([
                                'across' => Ui::t('Across All Items'),
                                'each' => Ui::t('Each Item'),
                            ])
                            ->default('across')
                            ->required(),
                    ])
                    ->columns(2),

                Section::make(Ui::t('Usage Limits'))
                    ->schema([
                        TextInput::make('usage_limit')
                            ->label(Ui::t('Total Usage Limit'))
                            ->numeric()
                            ->nullable()
                            ->helperText(Ui::t('Leave empty for unlimited')),

                        Toggle::make('once_per_customer')
                            ->label(Ui::t('Limit to one use per customer')),
                    ])
                    ->columns(2),

                Section::make(Ui::t('Active Dates'))
                    ->schema([
                        DateTimePicker::make('starts_at')
                            ->label(Ui::t('Start Date'))
                            ->nullable(),

                        DateTimePicker::make('ends_at')
                            ->label(Ui::t('End Date'))
                            ->nullable(),
                    ])
                    ->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')
                    ->label(Ui::t('Discount'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('store.shop_domain')
                    ->label(Ui::t('Store'))
                    ->visibleFrom('md')
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('formatted_value')
                    ->label(Ui::t('Value'))
                    ->badge()
                    ->color('success'),

                TextColumn::make('value_type')
                    ->label(Ui::t('Type'))
                    ->visibleFrom('md')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'percentage' => Ui::t('Percentage'),
                        'fixed_amount' => Ui::t('Fixed amount'),
                        default => ucfirst(str_replace('_', ' ', $state)),
                    }),

                TextColumn::make('status')
                    ->label(Ui::t('Status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'active' => Ui::t('Active'),
                        'scheduled' => Ui::t('Scheduled'),
                        'expired' => Ui::t('Expired'),
                        default => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'active' => 'success',
                        'scheduled' => 'warning',
                        'expired' => 'danger',
                        default => 'gray',
                    }),

                TextColumn::make('discountCodes_count')
                    ->label(Ui::t('Codes'))
                    ->visibleFrom('md')
                    ->counts('discountCodes')
                    ->badge(),

                TextColumn::make('starts_at')
                    ->label(Ui::t('Starts'))
                    ->visibleFrom('md')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('ends_at')
                    ->label(Ui::t('Ends'))
                    ->visibleFrom('md')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('store_id')
                    ->label(Ui::t('Store'))
                    ->options(Store::pluck('shop_domain', 'id')->toArray()),

                SelectFilter::make('value_type')
                    ->label(Ui::t('Type'))
                    ->options([
                        'percentage' => Ui::t('Percentage'),
                        'fixed_amount' => Ui::t('Fixed Amount'),
                    ]),
            ])
            ->actions([
                ViewAction::make(),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->bulkActions([
                DeleteBulkAction::make(),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => \LaravelShopifySdk\Filament\Resources\DiscountResource\Pages\ListDiscounts::route('/'),
            'create' => \LaravelShopifySdk\Filament\Resources\DiscountResource\Pages\CreateDiscount::route('/create'),
            'edit' => \LaravelShopifySdk\Filament\Resources\DiscountResource\Pages\EditDiscount::route('/{record}/edit'),
        ];
    }
}
