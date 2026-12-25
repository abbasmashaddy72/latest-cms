<?php

declare(strict_types=1);

namespace Modules\Base\Contracts;

interface ModulePermissionCatalogue
{
    public function modules(): array;

    public function forModule(string $module): array;

    public function prefixes(string $resourceClass): array;

    public function surfacePermission(string $class, string $kind): ?string;

    public function baselineFor(string $scope): array;

    public function forPanels(array $panels, array $modules): array;
}
