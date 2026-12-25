<?php

declare(strict_types=1);

namespace Modules\Base\Settings;

use LogicException;

class CentralSettingsContextResolver implements SettingsContextResolver
{
    public function resolve(SettingsScope $scope): SettingsContext
    {
        if ($scope === SettingsScope::Tenant) {
            throw new LogicException('Tenant settings require an initialized tenant context.');
        }

        return new SettingsContext((string) config('base.central_connection'), 'central');
    }
}
