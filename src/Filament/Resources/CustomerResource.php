<?php

declare(strict_types=1);

namespace LaravelShopifySdk\Filament\Resources;

use Filament\Forms;
use Filament\Schemas\Schema;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use LaravelShopifySdk\Filament\NavigationGroup;
use LaravelShopifySdk\Filament\NavigationIcon;
use LaravelShopifySdk\Filament\Resources\CustomerResource\Pages;
use LaravelShopifySdk\Filament\Support\Ui;
use LaravelShopifySdk\Filament\Traits\HasShopifyPermissions;
use LaravelShopifySdk\Models\Core\Customer;
use LaravelShopifySdk\Filament\Concerns\HasShopifyLabels;
use LaravelShopifySdk\Filament\Concerns\HasShopifySlug;
use BackedEnum;

class CustomerResource extends Resource
{
    use HasShopifyPermissions;
    use HasShopifyLabels;
    use HasShopifySlug;

    protected static ?string $resourceKey = 'customer';

    protected static ?string $model = Customer::class;

    protected static string|\BackedEnum|null $navigationIcon = NavigationIcon::OutlinedUsers;

    protected static \UnitEnum|string|null $navigationGroup = NavigationGroup::Shopify;

    protected static ?int $navigationSort = 4;

    protected static function getPermissionPrefix(): string
    {
        return 'customers';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Forms\Components\TextInput::make('first_name')
                    ->label(Ui::t('First name'))
                    ->maxLength(255),
                Forms\Components\TextInput::make('last_name')
                    ->label(Ui::t('Last name'))
                    ->maxLength(255),
                Forms\Components\TextInput::make('email')
                    ->label(Ui::t('Email'))
                    ->email()
                    ->maxLength(255),
                Forms\Components\TextInput::make('phone')
                    ->label(Ui::t('Phone'))
                    ->tel()
                    ->maxLength(255),
                Forms\Components\TextInput::make('orders_count')
                    ->label(Ui::t('Orders count'))
                    ->numeric(),
                Forms\Components\TextInput::make('total_spent')
                    ->label(Ui::t('Total spent'))
                    ->numeric(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('full_name')
                    ->label(Ui::t('Name'))
                    ->searchable(['first_name', 'last_name'])
                    ->sortable(['first_name', 'last_name'])
                    ->weight('bold')
                    ->getStateUsing(fn (Customer $record) => trim("{$record->first_name} {$record->last_name}") ?: ($record->email ?: $record->phone)),
                Tables\Columns\TextColumn::make('email')
                    ->label(Ui::t('Email'))
                    ->visibleFrom('md')
                    ->searchable()
                    ->sortable()
                    ->icon('heroicon-m-envelope')
                    ->copyable(),
                Tables\Columns\TextColumn::make('phone')
                    ->label(Ui::t('Phone'))
                    ->visibleFrom('md')
                    ->searchable()
                    ->sortable()
                    ->icon('heroicon-m-phone')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('orders_count')
                    ->label(Ui::t('Orders'))
                    ->alignCenter()
                    ->badge()
                    ->color('info')
                    ->sortable(),
                Tables\Columns\TextColumn::make('total_spent')
                    ->label(Ui::t('Total spent'))
                    ->formatStateUsing(fn ($state, $record) => \LaravelShopifySdk\Helpers\CurrencyHelper::format($state ?? 0, $record->store?->currency ?? 'USD'))
                    ->weight('semibold')
                    ->color('success')
                    ->sortable(),
                Tables\Columns\TextColumn::make('state')
                    ->label(Ui::t('State'))
                    ->visibleFrom('md')
                    ->badge()
                    ->formatStateUsing(fn ($state) => match (strtolower((string) $state)) {
                        'enabled' => Ui::t('Enabled'),
                        'disabled' => Ui::t('Disabled'),
                        'invited' => Ui::t('Invited'),
                        'declined' => Ui::t('Declined'),
                        default => $state,
                    })
                    ->colors([
                        'success' => 'enabled',
                        'danger' => 'disabled',
                        'warning' => 'invited',
                        'gray' => 'declined',
                    ])
                    ->sortable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('shopify_updated_at')
                    ->label(Ui::t('Shopify updated at'))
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
                Tables\Filters\SelectFilter::make('state')
                    ->label(Ui::t('State'))
                    ->options([
                        'enabled' => Ui::t('Enabled'),
                        'disabled' => Ui::t('Disabled'),
                        'invited' => Ui::t('Invited'),
                        'declined' => Ui::t('Declined'),
                    ])
                    ->multiple(),
            ])
            ->actions([
                // Actions can be added here if needed
            ])
            ->bulkActions([
                // Bulk actions can be added here if needed
            ])
            ->defaultSort('shopify_updated_at', 'desc');
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCustomers::route('/'),
            'view' => Pages\ViewCustomer::route('/{record}'),
        ];
    }
}
