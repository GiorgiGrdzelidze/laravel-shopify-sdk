<?php

declare(strict_types=1);

namespace LaravelShopifySdk\Filament\Resources;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use LaravelShopifySdk\Filament\NavigationGroup;
use LaravelShopifySdk\Filament\Resources\RoleResource\Pages;
use LaravelShopifySdk\Filament\Support\Ui;
use LaravelShopifySdk\Filament\Traits\HasShopifyPermissions;
use LaravelShopifySdk\Models\Access\Permission;
use LaravelShopifySdk\Models\Access\Role;
use LaravelShopifySdk\Filament\Concerns\HasShopifyLabels;
use LaravelShopifySdk\Filament\Concerns\HasShopifySlug;

class RoleResource extends Resource
{
    use HasShopifyPermissions;
    use HasShopifyLabels;
    use HasShopifySlug;

    protected static ?string $resourceKey = 'role';

    protected static ?string $model = Role::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-shield-check';

    protected static \UnitEnum|string|null $navigationGroup = NavigationGroup::AccessControl;

    protected static ?int $navigationSort = 10;

    protected static function getPermissionPrefix(): string
    {
        return 'settings.roles';
    }

    public static function canViewAny(): bool
    {
        return static::checkPermission('settings.roles');
    }

    public static function canCreate(): bool
    {
        return static::checkPermission('settings.roles');
    }

    public static function form(Schema $form): Schema
    {
        return $form
            ->components([
                Section::make(Ui::t('Role Information'))
                    ->icon('heroicon-o-shield-check')
                    ->schema([
                        TextInput::make('name')
                            ->label(Ui::t('Role Name'))
                            ->required()
                            ->maxLength(255)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn ($state, callable $set) =>
                                $set('slug', Str::slug($state))
                            )
                            ->columnSpan(1),

                        TextInput::make('slug')
                            ->label(Ui::t('Slug'))
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true)
                            ->columnSpan(1),

                        Textarea::make('description')
                            ->label(Ui::t('Description'))
                            ->rows(2)
                            ->columnSpanFull(),

                        Checkbox::make('is_default')
                            ->label(Ui::t('Default role for new users'))
                            ->helperText(Ui::t('New users will automatically be assigned this role'))
                            ->columnSpanFull(),
                    ])
                    ->columns(2)
                    ->columnSpanFull(),

                Section::make(Ui::t('Permissions'))
                    ->icon('heroicon-o-key')
                    ->description(Ui::t('Select the permissions for this role'))
                    ->schema(function () {
                        $grouped = Permission::getGrouped();
                        $components = [];

                        foreach ($grouped as $group => $permissions) {
                            $components[] = CheckboxList::make('permissions')
                                ->label(self::groupLabel((string) $group))
                                ->options($permissions)
                                ->columns(2)
                                ->bulkToggleable()
                                ->columnSpanFull();
                        }

                        if (empty($components)) {
                            $components[] = CheckboxList::make('permissions')
                                ->label(Ui::t('Permissions'))
                                ->options(Permission::pluck('name', 'slug')->toArray())
                                ->columns(2)
                                ->bulkToggleable()
                                ->columnSpanFull();
                        }

                        return $components;
                    })
                    ->collapsible()
                    ->columnSpanFull(),
            ]);
    }

    protected static function groupLabel(string $group): string
    {
        return match ($group) {
            '' => Ui::t('General'),
            'stores' => Ui::t('Stores'),
            'products' => Ui::t('Products'),
            'orders' => Ui::t('Orders'),
            'customers' => Ui::t('Customers'),
            'inventory' => Ui::t('Inventory'),
            'sync' => Ui::t('Sync'),
            'settings' => Ui::t('Settings'),
            default => ucfirst($group),
        };
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label(Ui::t('Role'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('slug')
                    ->label(Ui::t('Slug'))
                    ->visibleFrom('md')
                    ->searchable()
                    ->color('gray'),

                TextColumn::make('permissions_count')
                    ->label(Ui::t('Permissions'))
                    ->counts('permissions')
                    ->badge()
                    ->color('info'),

                TextColumn::make('users_count')
                    ->label(Ui::t('Users'))
                    ->counts('users')
                    ->badge()
                    ->color('success'),

                IconColumn::make('is_default')
                    ->label(Ui::t('Default'))
                    ->visibleFrom('md')
                    ->boolean(),

                TextColumn::make('created_at')
                    ->label(Ui::t('Created'))
                    ->visibleFrom('md')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                //
            ])
            ->actions([
                EditAction::make(),
                DeleteAction::make()
                    ->before(function (Role $record) {
                        if ($record->slug === 'super-admin') {
                            Notification::make()
                                ->title(Ui::t('Cannot Delete'))
                                ->body(Ui::t('The Super Admin role cannot be deleted.'))
                                ->danger()
                                ->send();
                            return false;
                        }
                    }),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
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
            'index' => Pages\ListRoles::route('/'),
            'create' => Pages\CreateRole::route('/create'),
            'edit' => Pages\EditRole::route('/{record}/edit'),
        ];
    }
}
