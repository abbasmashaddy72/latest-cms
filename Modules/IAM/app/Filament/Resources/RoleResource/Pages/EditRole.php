<?php

declare(strict_types=1);

namespace Modules\IAM\Filament\Resources\RoleResource\Pages;

use BezhanSalleh\FilamentShield\Support\Utils;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Modules\IAM\Authorization\GrantManager;
use Modules\IAM\Filament\Resources\RoleResource;
use Modules\IAM\Models\Role;
use Modules\IAM\Support\UserContext;

/**
 * @property Role $record
 */
class EditRole extends EditRecord
{
    public Collection $permissions;

    protected static string $resource = RoleResource::class;

    protected ?bool $hasDatabaseTransactions = true;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make()->after(fn () => cache()->forget(UserContext::cacheKey('roles_count'))),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->permissions = collect(RoleResource::selectedPermissionNames($data));

        if ($this->record->name === Utils::getSuperAdminName()
            && $data['name'] !== $this->record->name) {
            throw ValidationException::withMessages(['name' => 'The Super Admin role cannot be renamed.']);
        }

        // The guard is immutable in the form; read its canonical value from
        // the existing role instead of accepting a submitted alteration.
        app(GrantManager::class)->validate(
            auth(UserContext::guard())->user(),
            (string) $data['name'],
            (string) $this->record->guard_name,
            $this->permissions->all(),
        );

        return [
            'name' => $data['name'],
            'guard_name' => $this->record->guard_name,
        ];
    }

    protected function afterSave(): void
    {
        app(GrantManager::class)->syncPanelPermissions(
            auth(UserContext::guard())->user(),
            $this->record,
            $this->permissions->all(),
            RoleResource::delegablePanelPermissionNames(),
        );
        cache()->forget(UserContext::cacheKey('roles_count'));
    }
}
