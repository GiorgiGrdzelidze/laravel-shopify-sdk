<?php

declare(strict_types=1);

namespace LaravelShopifySdk\Filament\Resources;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use LaravelShopifySdk\Filament\NavigationGroup;
use LaravelShopifySdk\Filament\Resources\PermissionResource\Pages;
use LaravelShopifySdk\Filament\Support\Ui;
use LaravelShopifySdk\Filament\Traits\HasShopifyPermissions;
use LaravelShopifySdk\Models\Access\Permission;
use LaravelShopifySdk\Filament\Concerns\HasShopifyLabels;
use LaravelShopifySdk\Filament\Concerns\HasShopifySlug;

class PermissionResource extends Resource
{
    use HasShopifyPermissions;
    use HasShopifyLabels;
    use HasShopifySlug;

    protected static ?string $resourceKey = 'permission';

    protected static ?string $model = Permission::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-key';

    protected static \UnitEnum|string|null $navigationGroup = NavigationGroup::AccessControl;

    protected static ?int $navigationSort = 11;

    protected static function getPermissionPrefix(): string
    {
        return 'settings.permissions';
    }

    public static function canViewAny(): bool
    {
        return static::checkPermission('settings.permissions');
    }

    public static function canCreate(): bool
    {
        return static::checkPermission('settings.permissions');
    }

    public static function form(Schema $form): Schema
    {
        return $form
            ->components([
                Section::make(Ui::t('Permission Information'))
                    ->icon('heroicon-o-key')
                    ->schema([
                        TextInput::make('name')
                            ->label(Ui::t('Permission Name'))
                            ->required()
                            ->maxLength(255)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn ($state, callable $set, callable $get) =>
                                $set('slug', ($get('group') ? $get('group') . '.' : '') . Str::slug($state, '_'))
                            )
                            ->columnSpan(1),

                        Select::make('group')
                            ->label(Ui::t('Group'))
                            ->options(self::groupLabels())
                            ->searchable()
                            ->live()
                            ->afterStateUpdated(fn ($state, callable $set, callable $get) =>
                                $set('slug', ($state ? $state . '.' : '') . Str::slug($get('name') ?? '', '_'))
                            )
                            ->columnSpan(1),

                        TextInput::make('slug')
                            ->label(Ui::t('Slug'))
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true)
                            ->helperText(Ui::t('Used in code to check permissions'))
                            ->columnSpanFull(),

                        Textarea::make('description')
                            ->label(Ui::t('Description'))
                            ->rows(2)
                            ->columnSpanFull(),
                    ])
                    ->columns(2)
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('group')
                    ->label(Ui::t('Group'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => self::groupLabels()[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        'stores' => 'primary',
                        'products' => 'success',
                        'orders' => 'warning',
                        'customers' => 'info',
                        'inventory' => 'danger',
                        'sync' => 'gray',
                        'settings' => 'purple',
                        default => 'gray',
                    })
                    ->sortable(),

                TextColumn::make('name')
                    ->label(Ui::t('Permission'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('slug')
                    ->label(Ui::t('Slug'))
                    ->visibleFrom('md')
                    ->searchable()
                    ->color('gray')
                    ->copyable(),

                TextColumn::make('roles_count')
                    ->label(Ui::t('Roles'))
                    ->counts('roles')
                    ->badge()
                    ->color('info'),

                TextColumn::make('description')
                    ->label(Ui::t('Description'))
                    ->visibleFrom('md')
                    ->limit(50)
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('group')
                    ->label(Ui::t('Group'))
                    ->options(self::groupLabels()),
            ])
            ->actions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('group');
    }

    /**
     * @return array<string, string>
     */
    protected static function groupLabels(): array
    {
        return [
            'stores' => Ui::t('Stores'),
            'products' => Ui::t('Products'),
            'orders' => Ui::t('Orders'),
            'customers' => Ui::t('Customers'),
            'inventory' => Ui::t('Inventory'),
            'sync' => Ui::t('Sync'),
            'settings' => Ui::t('Settings'),
        ];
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
            'index' => Pages\ListPermissions::route('/'),
            'create' => Pages\CreatePermission::route('/create'),
            'edit' => Pages\EditPermission::route('/{record}/edit'),
        ];
    }
}
