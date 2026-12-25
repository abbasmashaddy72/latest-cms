<?php

declare(strict_types=1);

namespace Modules\Security\Filament\Central\Resources;

use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Modules\Filament\Resources\AuthorizedResource;
use Modules\Security\Filament\Central\Resources\WhitelistedIpResource\Pages\ManageWhitelistedIps;
use Modules\Security\Models\WhitelistedIp;

class WhitelistedIpResource extends AuthorizedResource
{
    protected static ?int $navigationSort = 16;

    protected static ?string $model = WhitelistedIp::class;

    protected static string|BackedEnum|null $navigationIcon = 'tabler-check';

    public static function getNavigationLabel(): string
    {
        return __('security::navigations.labels.whitelisted_ips');
    }

    public static function getModelLabel(): string
    {
        return __('security::navigations.singular.whitelisted_ip');
    }

    public static function getNavigationGroup(): string
    {
        return __('security::navigations.groups.firewall');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Fieldset::make()
                ->schema([
                    TextInput::make('ip_address')
                        ->label(__('security::labels.ip_address'))
                        ->required()
                        ->maxLength(255),
                    TextInput::make('reason')
                        ->label(__('security::labels.reason'))
                        ->maxLength(255)
                        ->default(null),
                ])
                ->columns([
                    'default' => 1,
                    'lg' => 2,
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('ip_address')
                ->label(__('security::labels.ip_address'))
                ->badge()
                ->color('success')
                ->searchable(),
            TextColumn::make('reason')
                ->label(__('security::labels.reason'))
                ->badge()
                ->color(fn (string $state) => str_contains(strtolower($state), 'admin') ? 'info' : 'gray')
                ->searchable()
                ->toggleable(),
            TextColumn::make('created_at')
                ->label(__('security::labels.created_at'))
                ->dateTime()
                ->sortable()
                ->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('updated_at')
                ->label(__('security::labels.updated_at'))
                ->dateTime()
                ->sortable()
                ->toggleable(isToggledHiddenByDefault: true),
        ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageWhitelistedIps::route('/')];
    }
}
