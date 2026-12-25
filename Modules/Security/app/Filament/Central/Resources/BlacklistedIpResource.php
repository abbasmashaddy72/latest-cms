<?php

declare(strict_types=1);

namespace Modules\Security\Filament\Central\Resources;

use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Modules\Filament\Resources\AuthorizedResource;
use Modules\Security\Filament\Central\Resources\BlacklistedIpResource\Pages\ManageBlacklistedIps;
use Modules\Security\Models\BlacklistedIp;

class BlacklistedIpResource extends AuthorizedResource
{
    protected static ?int $navigationSort = 13;

    protected static ?string $model = BlacklistedIp::class;

    protected static string|BackedEnum|null $navigationIcon = 'tabler-ban';

    public static function getNavigationLabel(): string
    {
        return __('security::navigations.labels.blacklisted_ips');
    }

    public static function getModelLabel(): string
    {
        return __('security::navigations.singular.blacklisted_ip');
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
                    Select::make('tenant_id')
                        ->label(__('security::labels.tenant'))
                        ->relationship('tenant', 'company_name')
                        ->default(null),
                    TextInput::make('url')
                        ->label(__('security::labels.url'))
                        ->maxLength(255)
                        ->default(null),
                    TextInput::make('reason')
                        ->label(__('security::labels.reason'))
                        ->maxLength(255)
                        ->default(null),
                    DateTimePicker::make('blacklisted_at')
                        ->label(__('security::labels.blacklisted_at'))
                        ->required(),
                    DateTimePicker::make('expires_at')->label(__('security::labels.expires_at')),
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
                ->color('danger')
                ->searchable(),
            TextColumn::make('reason')
                ->label(__('security::labels.reason'))
                ->badge()
                ->color(fn (string $state) => match (true) {
                    str_contains(strtolower($state), 'rate') => 'warning',
                    str_contains(strtolower($state), 'suspicious') => 'danger',
                    default => 'gray',
                })->searchable(),
            TextColumn::make('url')
                ->label(__('security::labels.url'))
                ->limit(40)
                ->tooltip(fn ($record) => $record->url)
                ->toggleable(),
            TextColumn::make('tenant.company_name')
                ->label(__('security::labels.company_name'))
                ->color('info')
                ->searchable()
                ->toggleable(),
            TextColumn::make('blacklisted_at')
                ->label(__('security::labels.blacklisted_at'))
                ->dateTime()
                ->sortable(),
            TextColumn::make('expires_at')
                ->label(__('security::labels.expires_at'))
                ->formatStateUsing(fn ($state) => $state ? Carbon::parse($state)
                    ->diffForHumans() : '∞')
                ->color(fn ($state) => Carbon::parse($state)
                    ->isPast() ? 'gray' : 'success')
                ->sortable(),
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
            ->filters([
                SelectFilter::make('status')
                    ->label(__('security::labels.status'))
                    ->options([
                        'active' => __('security::labels.active'),
                        'expired' => __('security::labels.expired'),
                    ])
                    ->query(function (Builder $query, $state) {
                        if ($state === 'active') {
                            $query->where(function ($q) {
                                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
                            });
                        }

                        if ($state === 'expired') {
                            $query->whereNotNull('expires_at')->where('expires_at', '<', now());
                        }
                    }),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])])
            ->defaultSort('blacklisted_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ManageBlacklistedIps::route('/')];
    }
}
