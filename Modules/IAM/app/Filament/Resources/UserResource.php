<?php

declare(strict_types=1);

namespace Modules\IAM\Filament\Resources;

use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Malzariey\FilamentDaterangepickerFilter\Filters\DateRangeFilter;
use Modules\Base\Support\FormatHelpers;
use Modules\Filament\Forms\UploadHelp;
use Modules\IAM\Authorization\GrantManager;
use Modules\IAM\Authorization\UserVisibility;
use Modules\IAM\Filament\Resources\UserResource\Pages\CreateUser;
use Modules\IAM\Filament\Resources\UserResource\Pages\EditUser;
use Modules\IAM\Filament\Resources\UserResource\Pages\ListUsers;
use Modules\IAM\Filament\Resources\UserResource\Pages\ViewUser;
use Modules\IAM\Support\UserContext;
use Modules\Tenant\Filament\Resources\EntitledResource;
use Modules\Tenant\Services\ModuleManager;
use Tapp\FilamentAuthenticationLog\RelationManagers\AuthenticationLogsRelationManager;

class UserResource extends EntitledResource
{
    protected static string $requiredModule = 'iam';

    protected static string|BackedEnum|null $navigationIcon = 'tabler-users';

    protected static ?int $navigationSort = 10;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getModel(): string
    {
        return UserContext::model();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return ! UserContext::isTenant() || ! app(ModuleManager::class)->isAvailable('hrm');
    }

    public static function getNavigationLabel(): string
    {
        return __('iam::navigations.labels.users');
    }

    public static function getModelLabel(): string
    {
        return __('iam::navigations.user');
    }

    public static function getPluralModelLabel(): string
    {
        return __('iam::navigations.users');
    }

    public static function getNavigationGroup(): string
    {
        return __('iam::navigations.groups.user_management');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('iam::labels.sections.profile.title'))
                ->description(__('iam::labels.sections.profile.description'))
                ->icon('tabler-user-circle')
                ->schema([
                    ...(UserContext::isTenant() ? [
                        SpatieMediaLibraryFileUpload::make('avatar')
                            ->helperText(fn ($component): string => UploadHelp::for($component))
                            ->label(__('iam::labels.avatar'))
                            ->collection('avatars')
                            ->acceptedFileTypes([
                                'image/jpeg',
                                'image/jpg',
                                'image/png',
                            ])->avatar()
                            ->imageEditor()
                            ->visible(fn (): bool => UserContext::isTenant()),
                    ] : []),
                    TextInput::make('name')
                        ->label(__('iam::labels.name'))
                        ->required()
                        ->maxLength(255)
                        ->autofocus(),
                    TextInput::make('email')
                        ->label(__('iam::labels.email'))
                        ->email()
                        ->unique(ignoreRecord: true)
                        ->required()
                        ->maxLength(255),
                ])
                ->columns([
                    'default' => 1,
                    'md' => 2,
                    'xl' => 3,
                ]),
            Section::make(__('iam::labels.sections.access.title'))
                ->description(__('iam::labels.sections.access.description'))
                ->icon('tabler-shield-lock')
                ->schema([
                    ...(self::shouldShowBranchField() ? [
                        Select::make('branch_id')
                            ->label(__('iam::labels.branch'))
                            ->relationship('branch', 'name')
                            ->preload()
                            ->required()
                            ->visible(fn (): bool => self::shouldShowBranchField()),
                    ] : []),
                    Select::make('roles')
                        ->label(__('iam::labels.assigned_roles'))
                        ->relationship(
                            name: 'roles',
                            titleAttribute: 'name',
                            modifyQueryUsing: fn (Builder $query): Builder => $query->where('guard_name', UserContext::guard())
                        )
                        ->multiple()
                        ->saveRelationshipsUsing(function ($component, $record, $state): void {
                            app(GrantManager::class)->assignRoles(auth(UserContext::guard())->user(), $record, array_map('intval', $state ?? []));
                        })->required()
                        ->preload(),
                    ToggleButtons::make('is_active')
                        ->label(__('iam::labels.is_active'))
                        ->boolean()
                        ->default(true)
                        ->grouped()
                        ->required(),
                ])
                ->columns([
                    'default' => 1,
                    'md' => 2,
                    'xl' => 3,
                ]),
            Section::make(__('iam::labels.sections.security.title'))
                ->description(__('iam::labels.sections.security.description'))
                ->icon('tabler-key')
                ->schema([
                    TextInput::make('password')
                        ->label(__('iam::labels.password'))
                        ->password()
                        ->revealable()
                        ->visible(fn (string $operation): bool => ! in_array($operation, ['create', 'createOption'], true))
                        ->dehydrated(fn (?string $state): bool => filled($state))
                        ->autocomplete('new-password')
                        ->helperText(__('iam::messages.password_helper_text')),
                    ToggleButtons::make('force_renew_password')
                        ->label(__('iam::labels.force_renew_password'))
                        ->boolean()
                        ->default(true)
                        ->grouped()
                        ->required(),
                ])
                ->columns([
                    'default' => 1,
                    'md' => 2,
                ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('iam::labels.sections.profile.title'))
                ->schema([
                    TextEntry::make('name')
                        ->label(__('iam::labels.name'))
                        ->placeholder('—'),
                    TextEntry::make('email')
                        ->wrap()
                        ->label(__('iam::labels.email'))
                        ->placeholder('—')
                        ->copyable(),
                    TextEntry::make('email_verified_at')
                        ->label(__('iam::labels.email_verified_at'))
                        ->dateTime()
                        ->placeholder('—'),
                ])
                ->columns([
                    'default' => 1,
                    'md' => 2,
                    'xl' => 3,
                ]),
            Section::make(__('iam::labels.sections.access.title'))
                ->schema([
                    IconEntry::make('is_active')
                        ->label(__('iam::labels.is_active'))
                        ->boolean(),
                    TextEntry::make('branch.name')
                        ->label(__('iam::labels.branch'))
                        ->placeholder('—')
                        ->visible(fn (): bool => tenancy()->initialized),
                    TextEntry::make('roles.name')
                        ->label(__('iam::labels.assigned_roles'))
                        ->badge()
                        ->placeholder('—')
                        ->listWithLineBreaks()
                        ->limitList(5)
                        ->expandableLimitedList(),
                ])
                ->columns([
                    'default' => 1,
                    'md' => 2,
                    'xl' => 3,
                ]),
            Section::make(__('iam::labels.sections.security.title'))
                ->schema([
                    IconEntry::make('force_renew_password')
                        ->label(__('iam::labels.force_renew_password'))
                        ->boolean(),
                    TextEntry::make('created_at')
                        ->label(__('iam::labels.created_at'))
                        ->dateTime()
                        ->placeholder('—'),
                    TextEntry::make('updated_at')
                        ->label(__('iam::labels.updated_at'))
                        ->dateTime()
                        ->placeholder('—'),
                ])
                ->columns([
                    'default' => 1,
                    'md' => 2,
                    'xl' => 3,
                ])->collapsible(),
        ]);
    }

    public static function table(Table $table): Table
    {
        $columns = [
            TextColumn::make('name')
                ->label(__('iam::labels.name'))
                ->sortable()
                ->searchable()
                ->weight('medium'),
            TextColumn::make('email')
                ->label(__('iam::labels.email'))
                ->searchable()
                ->sortable()
                ->copyable()
                ->copyMessage(fn () => FormatHelpers::formatCopyMessage(__('iam::labels.email')))
                ->copyMessageDuration(1500)
                ->icon('ri-mail-line')
                ->iconColor('indigo'),
            TextColumn::make('roles.name')
                ->label(__('iam::labels.assigned_roles'))
                ->badge()
                ->separator(',')
                ->toggleable(),
        ];

        if (self::shouldShowBranchField()) {
            $columns[] = TextColumn::make('branch.name')
                ->label(__('iam::labels.branch'))
                ->sortable()
                ->toggleable();
        }
        $columns = [
            ...$columns,
            IconColumn::make('is_active')
                ->label(__('iam::labels.is_active'))
                ->boolean()
                ->sortable(),
            TextColumn::make('email_verified_at')
                ->label(__('iam::labels.email_verified_at'))
                ->dateTime()
                ->placeholder(__('iam::labels.email_verified_at_placeholder'))
                ->sortable()
                ->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('created_at')
                ->label(__('iam::labels.created_at'))
                ->dateTime()
                ->sortable()
                ->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('updated_at')
                ->label(__('iam::labels.updated_at'))
                ->dateTime()
                ->sortable()
                ->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('deleted_at')
                ->label(__('iam::labels.deleted_at'))
                ->dateTime()
                ->sortable()
                ->toggleable(isToggledHiddenByDefault: true),
        ];

        return $table->columns($columns)
            ->defaultSort('name')
            ->filters([
                SelectFilter::make('roles')
                    ->label(__('iam::labels.assigned_roles'))
                    ->multiple()
                    ->relationship(
                        name: 'roles',
                        titleAttribute: 'name',
                        modifyQueryUsing: fn (Builder $query): Builder => $query->where('guard_name', UserContext::guard())
                    )
                    ->preload(),
                TernaryFilter::make('is_active')->label(__('iam::labels.is_active')),
                DateRangeFilter::make('created_at')->label(__('iam::labels.created_at')),
                DateRangeFilter::make('email_verified_at')->label(__('iam::labels.email_verified_at')),
                TrashedFilter::make(),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make(),
                    EditAction::make(),
                    DeleteAction::make(),
                    ForceDeleteAction::make(),
                    RestoreAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [AuthenticationLogsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'view' => ViewUser::route('/{record}'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
        app(UserVisibility::class)->apply($query, auth(UserContext::guard())->user());

        return $query;
    }

    private static function shouldShowBranchField(): bool
    {
        return UserContext::isTenant() && tenant()?->branches()->count() > 1;
    }
}
