<?php

declare(strict_types=1);

namespace Modules\IAM\Filament\Pages;

use BackedEnum;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Modules\Filament\Concerns\HasNavigationTitle;
use Modules\IAM\Authorization\InspectorOptions;
use Modules\IAM\Contracts\AuthorizationInspector as Inspector;
use Modules\Tenant\Exceptions\ModuleUnavailable;
use Modules\Tenant\Services\ModuleFeatureCatalogue;

/** @property-read Schema $form */
abstract class AuthorizationInspector extends Page
{
    use HasNavigationTitle;
    use HasPageShield {
        canAccess as private shieldCanAccess;
    }

    public ?array $data = [];

    public ?array $decision = null;

    protected static ?int $navigationSort = 10;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shield-check';

    protected string $view = 'iam::filament.authorization-inspector';

    public static function canAccess(): bool
    {
        if (app(ModuleFeatureCatalogue::class)->disabledClass(static::class, 'page') !== null) {
            return false;
        }

        // The concrete Central page shares this IAM-owned Shield permission
        // with the impersonation-only tenant inspector.
        if (! Filament::auth()->check() || ! static::shieldCanAccess()) {
            return false;
        }

        return app(Inspector::class)->canInspect();
    }

    public static function getNavigationLabel(): string
    {
        return __('iam::navigations.permission_inspector');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('iam::navigations.groups.access_management');
    }

    public function mount(): void
    {
        if (
            Filament::auth()->check()
            && ($module = app(ModuleFeatureCatalogue::class)->disabledClass(static::class, 'page')) !== null
        ) {
            throw new ModuleUnavailable($module);
        }

        static::authorizeInspector();
        $this->form->fill();
    }

    public function hydrate(): void
    {
        if (
            Filament::auth()->check()
            && ($module = app(ModuleFeatureCatalogue::class)->disabledClass(static::class, 'page')) !== null
        ) {
            throw new ModuleUnavailable($module);
        }

        static::authorizeInspector();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('resource')
                ->label(__('iam::labels.resource'))
                ->options(fn (): array => app(InspectorOptions::class)->resources())
                ->live()
                ->afterStateUpdated(function (Set $set): void {
                    $set('record_id', null);
                    $this->decision = null;
                })->required(),
            Select::make('record_id')
                ->label(__('iam::labels.record'))
                ->getSearchResultsUsing(fn (Get $get, string $search): array => $get('resource')
                    ? app(InspectorOptions::class)->records((string) $get('resource'), $search) : [])
                ->getOptionLabelUsing(fn (Get $get, $value): ?string => $get('resource') && $value !== null
                    ? app(InspectorOptions::class)->recordLabelFor((string) $get('resource'), (string) $value) : null)
                ->required(),
            Select::make('actor_id')
                ->label(__('iam::labels.actor'))
                ->getSearchResultsUsing(fn (string $search): array => app(InspectorOptions::class)->actors($search))
                ->getOptionLabelUsing(fn ($value): ?string => $value !== null
                    ? app(InspectorOptions::class)->actorLabelFor((string) $value) : null)
                ->required(),
            Select::make('ability')
                ->label(__('iam::labels.ability'))
                ->options(array_combine(['view', 'update', 'delete', 'assign', 'release', 'move', 'restore', 'replicate'], ['View', 'Update', 'Delete', 'Assign', 'Release', 'Move', 'Restore', 'Replicate']))
                ->required(),
        ])
            ->statePath('data');
    }

    public function inspect(): void
    {
        $this->decision = null;
        static::authorizeInspector();
        $data = $this->form->getState();
        app(InspectorOptions::class)->authorizeSelection((string) $data['resource'], (string) $data['record_id'], (string) $data['actor_id']);
        $this->decision = app(Inspector::class)->inspect((string) $data['resource'], (string) $data['record_id'], (string) $data['ability'], (string) $data['actor_id']);
    }

    protected static function getPagePermission(): ?string
    {
        return static::getPermissionName();
    }

    protected static function getPermissionName(): string
    {
        return 'page_AuthorizationInspector';
    }

    protected static function authorizeInspector(): void
    {
        abort_unless(static::canAccess(), 403);
    }
}
