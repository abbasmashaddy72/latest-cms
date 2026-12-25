<?php

declare(strict_types=1);

namespace Modules\Base\Settings;

interface SettingsContextResolver
{
    public function resolve(SettingsScope $scope): SettingsContext;
}
