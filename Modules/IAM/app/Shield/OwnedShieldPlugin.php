<?php

declare(strict_types=1);

namespace Modules\IAM\Shield;

use BezhanSalleh\FilamentShield\FilamentShieldPlugin;
use Filament\Panel;
use Modules\IAM\Filament\Resources\RoleResource;

/** Locked Shield discovery delegates role administration to the IAM owner. */
class OwnedShieldPlugin extends FilamentShieldPlugin
{
    public function register(Panel $panel): void
    {
        $panel->resources([RoleResource::class]);
    }

    protected function getPluginDefaults(): array
    {
        return [
            ...parent::getPluginDefaults(),
            'navigationGroup' => __('iam::navigations.groups.user_management'),
            'navigationSort' => 13,
            'isGloballySearchable' => false,
        ];
    }
}
