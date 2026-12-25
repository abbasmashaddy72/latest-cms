<?php

declare(strict_types=1);

namespace Modules\IAM\Filament\Resources\RoleResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Modules\IAM\Authorization\GrantManager;
use Modules\IAM\Filament\Resources\RoleResource;
use Modules\IAM\Support\UserContext;

class CreateRole extends CreateRecord
{
    public Collection $permissions;

    protected static string $resource = RoleResource::class;

    protected ?bool $hasDatabaseTransactions = true;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->permissions = collect(RoleResource::selectedPermissionNames($data));
        $guard = UserContext::guard();
        app(GrantManager::class)->validate(
            auth($guard)->user(),
            (string) $data['name'],
            $guard,
            $this->permissions->all(),
        );

        return ['name' => $data['name'], 'guard_name' => $guard];
    }

    protected function afterCreate(): void
    {
        cache()->forget(UserContext::cacheKey('roles_count'));
    }

    protected function handleRecordCreation(array $data): Model
    {
        return app(GrantManager::class)->createRole(auth(UserContext::guard())->user(), $data['name'], $data['guard_name'], $this->permissions->all());
    }
}
