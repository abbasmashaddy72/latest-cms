<?php

declare(strict_types=1);

namespace Modules\Base\Contracts;

interface PermissionMigration
{
    /** @param list<string> $validPermissions
     * @return array{renamed:int, merged:int, retired:int}
     */
    public function migrate(string $guard, array $validPermissions, ?string $module = null): array;
}
