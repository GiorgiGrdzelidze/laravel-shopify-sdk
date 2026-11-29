<?php

declare(strict_types=1);

namespace LaravelShopifySdk\Filament\Resources;

use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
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
use LaravelShopifySdk\Models\Marketing\Metafield;
use LaravelShopifySdk\Models\Marketing\MetafieldDefinition;
use LaravelShopifySdk\Models\Core\Store;
use LaravelShopifySdk\Filament\Concerns\HasShopifyLabels;
use LaravelShopifySdk\Filament\Concerns\HasShopifySlug;
use LaravelShopifySdk\Filament\Traits\HasShopifyPermissions;

class MetafieldResource extends Resource
{
    use HasShopifyPermissions;
    use HasShopifyLabels;
    use HasShopifySlug;

    protected static ?string $resourceKey = 'metafield';

    protected static ?string $model = Metafield::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-code-bracket';

    protected static ?int $navigationSort = 15;

    protected static \UnitEnum|string|null $navigationGroup = NavigationGroup::Shopify;

    protected static function getPermissionPrefix(): string
    {
        return 'metafields';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make(Ui::t('Metafield'))
                    ->schema([
                        Select::make('store_id')
                            ->label(Ui::t('Store'))
                            ->options(Store::where('status', 'active')->pluck('shop_domain', 'id')->toArray())
                            ->required()
                            ->searchable(),

                        TextInput::make('namespace')
                            ->label(Ui::t('Namespace'))
                            ->required()
                            ->maxLength(255)
                            ->helperText(Ui::t('e.g., custom, my_fields')),

                        TextInput::make('key')
                            ->label(Ui::t('Key'))
                            ->required()
                            ->maxLength(255)
                            ->helperText(Ui::t('e.g., color, size, material')),

                        Select::make('type')
                            ->label(Ui::t('Type'))
                            ->options(self::typeLabels())
                            ->required()
                            ->searchable(),

                        Select::make('owner_type')
                            ->label(Ui::t('Owner Type'))
                            ->options(self::ownerTypeLabels())
                            ->required(),

                        TextInput::make('owner_id')
                            ->label(Ui::t('Owner ID'))
                            ->required()
                            ->helperText(Ui::t('Shopify GID of the owner')),

                        Textarea::make('value')
                            ->label(Ui::t('Value'))
                            ->required()
                            ->rows(3)
                            ->columnSpanFull(),
                    ])
                    ->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('full_key')
                    ->label(Ui::t('Key'))
                    ->searchable(['namespace', 'key'])
                    ->sortable(),

                TextColumn::make('store.shop_domain')
                    ->label(Ui::t('Store'))
                    ->visibleFrom('md')
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('owner_type')
                    ->label(Ui::t('Owner'))
                    ->badge()
                    ->formatStateUsing(fn (string $state) => self::ownerTypeLabels()[$state] ?? $state),

                TextColumn::make('type')
                    ->label(Ui::t('Type'))
                    ->visibleFrom('md')
                    ->badge()
                    ->color('gray'),

                TextColumn::make('value')
                    ->label(Ui::t('Value'))
                    ->visibleFrom('md')
                    ->limit(50)
                    ->tooltip(fn ($record) => $record->value),

                TextColumn::make('updated_at')
                    ->label(Ui::t('Updated'))
                    ->visibleFrom('md')
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('store_id')
                    ->label(Ui::t('Store'))
                    ->options(Store::pluck('shop_domain', 'id')->toArray()),

                SelectFilter::make('owner_type')
                    ->label(Ui::t('Owner Type'))
                    ->options(self::ownerTypeLabels()),

                SelectFilter::make('type')
                    ->label(Ui::t('Type'))
                    ->options(self::typeLabels()),
            ])
            ->actions([
                ViewAction::make(),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->bulkActions([
                DeleteBulkAction::make(),
            ])
            ->defaultSort('updated_at', 'desc');
    }

    /**
     * @return array<string, string>
     */
    public static function ownerTypeLabels(): array
    {
        return array_replace(MetafieldDefinition::getOwnerTypes(), [
            'PRODUCT' => Ui::t('Product'),
            'PRODUCTVARIANT' => Ui::t('Variant'),
            'COLLECTION' => Ui::t('Collection'),
            'CUSTOMER' => Ui::t('Customer'),
            'ORDER' => Ui::t('Order'),
            'SHOP' => Ui::t('Shop'),
        ]);
    }

    /**
     * @return array<string, string>
     */
    public static function typeLabels(): array
    {
        return array_replace(MetafieldDefinition::getMetafieldTypes(), [
            'single_line_text_field' => Ui::t('Single Line Text'),
            'multi_line_text_field' => Ui::t('Multi Line Text'),
            'number_integer' => Ui::t('Integer'),
            'number_decimal' => Ui::t('Decimal'),
            'boolean' => Ui::t('Boolean'),
            'date' => Ui::t('Date'),
            'date_time' => Ui::t('Date & Time'),
            'json' => 'JSON',
            'color' => Ui::t('Color'),
            'url' => 'URL',
            'money' => Ui::t('Money'),
            'rating' => Ui::t('Rating'),
            'rich_text_field' => Ui::t('Rich Text'),
            'file_reference' => Ui::t('File'),
            'list.single_line_text_field' => Ui::t('List (Text)'),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => \LaravelShopifySdk\Filament\Resources\MetafieldResource\Pages\ListMetafields::route('/'),
            'create' => \LaravelShopifySdk\Filament\Resources\MetafieldResource\Pages\CreateMetafield::route('/create'),
            'edit' => \LaravelShopifySdk\Filament\Resources\MetafieldResource\Pages\EditMetafield::route('/{record}/edit'),
        ];
    }
}
