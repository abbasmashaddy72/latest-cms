<?php

declare(strict_types=1);

namespace Modules\Base\Settings;

readonly class SettingsContext
{
    public function __construct(public string $connection, public string $scope, public ?string $tenantId = null) {}

    public function cacheKey(string $group): string
    {
        return $this->scope === 'tenant' ? "settings:tenant:{$this->tenantId}:{$group}" : "settings:central:{$group}";
    }
}
