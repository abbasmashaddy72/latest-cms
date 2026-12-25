<?php

declare(strict_types=1);

namespace Modules\IAM\Console;

use BezhanSalleh\FilamentShield\Support\Utils;
use Filament\Facades\Filament;
use Filament\Pages\Dashboard;
use Filament\Widgets\WidgetConfiguration;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Base\Diagnostics\Diagnostics;
use Modules\Base\Diagnostics\ModuleLog;
use Modules\IAM\Authorization\PermissionIdentifier;
use Modules\IAM\Authorization\PermissionMigrator;
use Modules\IAM\Authorization\ShieldPermissionCatalogue;
use Modules\Tenant\Models\Tenant;
use Modules\Tenant\Services\TenantContext;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;
use Throwable;

/**
 * Registered Shield surfaces plus explicitly panel-owned custom permissions.
 * Guards are enforced by panel registration; no guard-global custom discovery.
 */
class GeneratePermissions extends Command
{
    protected $signature = 'permissions:generate
        {--scope=all : all, central or tenant}
        {--module= : Restrict normal sync to one module}
        {--tenant= : Restrict tenant scope to one tenant}
        {--panel= : Restrict normal sync to one panel}
        {--dry-run : Preview without writing anything}
        {--debug-permissions : Log each resource and permission}
        {--override : Replace all permissions for each selected database guard}
        {--force : Acknowledge destructive override without interactive confirmation}
        {--no-super-admin-sync : Skip automatic Super Admin synchronization}
        {--inventory-only : Compare discovered permissions with current database rows without mutations}
        {--inventory-json= : Save a read-only inventory under storage/generated/evidence/*.json}';

    protected $description = 'Discover and synchronize Shield resource, page and widget permissions; optionally rebuild guard catalogues and Super Admin grants';

    /** @var array<string, int> */
    private array $counts = [
        'created' => 0,
        'existing' => 0,
        'skipped' => 0,
        'failed' => 0,
        'deleted' => 0,
        'fallbacks' => 0,
    ];

    /** @var array<string, array<string, mixed>> */
    private array $inventories = [];

    public function handle(): int
    {
        $this->counts = array_fill_keys(array_keys($this->counts), 0);
        $this->inventories = [];
        $scope = strtolower((string) $this->option('scope'));
        $tenantId = $this->option('tenant');
        $panelId = $this->option('panel');
        $module = $this->option('module');
        $override = (bool) $this->option('override');
        $inventoryOnly = (bool) $this->option('inventory-only');
        $inventoryPath = $this->option('inventory-json');

        if (! in_array($scope, ['all', 'central', 'tenant'], true)
            || ($tenantId !== null && $scope === 'central')
            || ($panelId !== null && ! isset(Filament::getPanels()[$panelId]))
            || ($module !== null && ! $this->moduleExists((string) $module))
            || ($override && ($module !== null || $panelId !== null))
            || ($inventoryOnly && $override)
            || ($inventoryPath !== null && ! $inventoryOnly)) {
            $this->components->error('Invalid selection. --override cannot be combined with --module or --panel.');

            return self::INVALID;
        }

        // Public-actor panels do not register IAMPlugin / Filament Shield.
        // Their domain grants are synchronized by the Portal module, not by Shield.
        if (in_array($panelId, ['customer', 'sub-agent'], true)) {
            $this->components->info('The selected external Portal panel does not use Shield permissions.');

            return self::SUCCESS;
        }

        if ($override && ! $this->option('dry-run') && ! $this->option('force')
            && ! $this->confirm('OVERRIDE will DELETE existing permission rows for selected guards, rebuild them, and reset role grants. Continue?', false)) {
            $this->components->warn('Override cancelled.');

            return self::FAILURE;
        }

        $this->components->info($inventoryOnly ? 'Shield read-only permission inventory' : ($override ? 'Shield FULL GUARD REBUILD' : 'Shield incremental sync'));
        $processed = 0;

        if ($scope !== 'tenant') {
            $processed++;
            $this->inContext('central', 'web', null);
        }

        if ($scope !== 'central') {
            try {
                if ($tenantId !== null) {
                    $tenant = Tenant::query()->whereKey($tenantId)->first();

                    if ($tenant === null) {
                        $this->components->error("Unknown tenant [{$tenantId}].");

                        return self::INVALID;
                    }
                    $processed++;
                    $this->forTenant($tenant);
                } else {
                    Tenant::query()
                        ->chunkById(100, function ($tenants) use (&$processed): void {
                            foreach ($tenants as $tenant) {
                                $processed++;
                                $this->forTenant($tenant);
                            }
                        });
                }
            } catch (Throwable $exception) {
                $this->counts['failed']++;
                ModuleLog::write('iam', 'permissions', 'shield.permission_generation.tenant_enumeration_failed', 'error', ['exception_class' => $exception::class]);
                $this->components->error('Tenant enumeration failed; see application log.');
            }
        }

        if ($inventoryOnly) {
            if ($inventoryPath !== null && ! $this->writeInventory((string) $inventoryPath)) {
                $this->counts['failed']++;
            }

            foreach ($this->inventories as $context => $inventory) {
                $this->components->info(sprintf(
                    '%s: declared/registered=%d; stored=%d; missing=%d; outside selection=%d; duplicates=%d',
                    $context,
                    $inventory['expected_count'],
                    $inventory['stored_count'],
                    $inventory['missing_count'],
                    $inventory['outside_selection_count'],
                    $inventory['duplicate_count'],
                ));
            }
        }

        $this->table(['Created / Would Create', 'Existing', 'Skipped', 'Failed', 'Deleted / Would Delete', 'Fallbacks'], [array_values($this->counts)]);

        if ($processed === 0) {
            $this->components->warn('No matching databases were found.');
        }

        return $this->counts['failed'] === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function forTenant(Tenant $tenant): void
    {
        // Shield belongs to the internal tenant workspace. Portal guards have
        // independent authentication and business authorization, not IAMPlugin.
        $this->inContext('tenant:' . $tenant->getTenantKey() . ':tenant', 'tenant', $tenant);
    }

    private function inContext(string $label, string $guard, ?Tenant $tenant): void
    {
        $work = function () use ($label, $guard): void {
            $registrar = app(PermissionRegistrar::class);

            try {
                // Important with Stancl Tenancy: never reuse one tenant's cache
                // after switching the DB connection to another tenant.
                if (! $this->option('inventory-only')) {
                    $registrar->forgetCachedPermissions();
                }
                $failuresBeforeDiscovery = $this->counts['failed'];
                $permissions = $this->discover($label, $guard);

                if ($this->counts['failed'] !== $failuresBeforeDiscovery) {
                    throw new RuntimeException('One or more registered resources could not be discovered; refusing partial updates.');
                }

                if ($permissions === []) {
                    $this->counts['skipped']++;
                    ModuleLog::write('iam', 'permissions', 'shield.permission_generation.empty_guard', 'warning', ['context' => $label, 'guard' => $guard]);
                    $this->components->warn("{$label}: no Shield keys discovered; database unchanged.");

                    return;
                }

                $names = array_keys($permissions);
                sort($names);
                $permissionModel = $registrar->getPermissionClass();
                $present = $permissionModel::query()
                    ->where('guard_name', $guard)
                    ->pluck('name')
                    ->all();
                $presentSet = array_fill_keys($present, true);

                if ($this->option('inventory-only')) {
                    // Query only: never generate, delete, or synchronize grants.
                    // 'outside selection' is NOT necessarily obsolete: another
                    // panel may share this database guard (central + CMS/web),
                    // and --module/--panel intentionally narrows discovery.
                    $storedCounts = array_count_values($present);
                    $outside = array_values(array_diff(array_keys($storedCounts), $names));
                    $missing = array_values(array_diff($names, array_keys($storedCounts)));
                    sort($outside);
                    sort($missing);
                    $duplicates = array_filter($storedCounts, static fn (int $count): bool => $count > 1);
                    ksort($duplicates);

                    $this->inventories[$label] = [
                        'guard' => $guard,
                        'scope' => (string) $this->option('scope'),
                        'panel_filter' => $this->option('panel'),
                        'module_filter' => $this->option('module'),
                        'expected_count' => count($names),
                        'stored_count' => count($present),
                        'missing_count' => count($missing),
                        'outside_selection_count' => count($outside),
                        'duplicate_count' => array_sum($duplicates) - count($duplicates),
                        'expected' => $permissions,
                        'stored' => array_keys($storedCounts),
                        'missing' => $missing,
                        'outside_selection' => $outside,
                        'duplicate_names' => $duplicates,
                    ];

                    return;
                }

                if (! $this->option('dry-run')) {
                    $migration = app(PermissionMigrator::class)->migrate($guard, $names, $this->option('module'));
                    $this->components->info($label . ': permission migration ' . json_encode($migration, JSON_THROW_ON_ERROR));
                }

                if ($this->option('override')) {
                    if ($this->option('dry-run')) {
                        $this->counts['deleted'] += count($present);
                        $this->counts['created'] += count($names);
                        $this->components->info("{$label}: would replace " . count($present) . ' existing permissions with ' . count($names) . ' Shield keys.');
                    } else {
                        $this->rebuild($guard, $names, $permissionModel);
                        $this->counts['deleted'] += count($present);
                        $this->counts['created'] += count($names);
                        $this->components->info("{$label}: replaced " . count($present) . ' permissions and restored Super Admin grants.');
                    }
                } else {
                    foreach ($names as $name) {
                        $status = 'existing';

                        if (isset($presentSet[$name])) {
                            $this->counts['existing']++;
                        } elseif ($this->option('dry-run')) {
                            $status = 'would_create';
                            $this->counts['created']++;
                        } else {
                            $permission = $permissionModel::query()->firstOrCreate(['name' => $name, 'guard_name' => $guard]);
                            $status = $permission->wasRecentlyCreated ? 'created' : 'existing';
                            $this->counts[$status]++;
                        }

                        if ($this->option('debug-permissions')) {
                            Diagnostics::record('iam', 'permissions', 'shield.permission_generation.permission', fn (): array => [
                                'context' => $label,
                                'guard' => $guard,
                                'name' => $name,
                                'owner' => $permissions[$name],
                                'status' => $status,
                            ], 'debug');
                        }
                    }

                    if (! $this->option('dry-run') && ! $this->option('no-super-admin-sync')) {
                        $this->syncSuperAdmin($guard, $permissionModel);
                    }
                    $this->components->info("{$label}: " . count($names) . ' Shield keys discovered.');
                }

                Diagnostics::record('iam', 'permissions', 'shield.permission_generation.completed', fn (): array => [
                    'context' => $label,
                    'guard' => $guard,
                    'discovered' => count($names),
                    'override' => (bool) $this->option('override'),
                    'dry_run' => (bool) $this->option('dry-run'),
                ], 'debug');
            } catch (Throwable $exception) {
                $this->counts['failed']++;
                $this->components->error(app()->environment('local')
                    ? "{$label}: " . $exception::class . ': ' . $exception->getMessage()
                    : "{$label}: failed. See application logs.");
                ModuleLog::write('iam', 'permissions', 'shield.permission_generation.context_failed', 'error', [
                    'context' => $label,
                    'guard' => $guard,
                    'exception_class' => $exception::class,
                ]);
            } finally {
                // Do this on the active connection BEFORE tenant context ends.
                // Inventory mode is read-only and must not invalidate shared caches.
                if (! $this->option('inventory-only')) {
                    $registrar->forgetCachedPermissions();
                }
            }
        };

        if ($tenant !== null) {
            try {
                $tenant->run($work);
            } catch (Throwable $exception) {
                $this->counts['failed']++;
                ModuleLog::write('iam', 'permissions', 'shield.permission_generation.tenant_failed', 'error', ['context' => $label, 'exception_class' => $exception::class]);
            }
        } else {
            app(TenantContext::class)->central($work);
        }
    }

    /** @return array<string, array{type:string,class:string,classes:list<string>,panels:list<string>}> */
    private function discover(string $label, string $guard): array
    {
        $items = [];
        $collisions = [];
        $panelsFound = 0;
        $catalogue = app(ShieldPermissionCatalogue::class);

        foreach (Filament::getPanels() as $registered) {
            if ($this->option('panel') !== null && $registered->getId() !== $this->option('panel')) {
                continue;
            }
            $panel = $registered;

            if ($panel->getId() === 'cms' && in_array($guard, ['web', 'tenant'], true)) {
                $panel = clone $registered;
                $panel->authGuard($guard);
            }

            if ($panel->getAuthGuard() !== $guard) {
                continue;
            }

            $panelsFound++;
            $panelId = $panel->getId();
            $resources = $panel->getResources();
            $pages = $panel->getPages();
            $widgets = [...$panel->getWidgets(), ...array_keys($catalogue->widgetDefinitionsForPanel($panelId))];
            Diagnostics::record('iam', 'permissions', 'shield.permission_generation.panel', fn (): array => [
                'context' => $label,
                'panel' => $panelId,
                'guard' => $guard,
                'resources' => count($resources),
                'pages' => count($pages),
                'widgets' => count($widgets),
            ], 'debug');

            if (Utils::isResourceTabEnabled()) {
                foreach ($resources as $resource) {
                    if ($catalogue->usesCustomAccess($resource, 'resources')) {
                        continue;
                    }

                    if (! $this->matchesModule($resource)
                        || in_array($resource, (array) config('filament-shield.resources.exclude', []), true)) {
                        continue;
                    }

                    try {
                        $identifier = app(PermissionIdentifier::class)->forResource($resource);
                        $resolution = $catalogue->registeredResourcePermissions(
                            $resource,
                            $identifier,
                            $catalogue->runtimeResourcePrefixes($resource),
                        );
                        $prefixes = $resolution['prefixes'];
                        $resourceNames = $resolution['names'];

                        if ($resolution['fallback']) {
                            $this->counts['fallbacks']++;
                            ModuleLog::write('iam', 'permissions', 'shield.permission_generation.empty_prefix_fallback', 'warning', [
                                'context' => $label,
                                'resource' => $resource,
                                'identifier' => $identifier,
                                'fallback_prefixes' => $prefixes,
                                'action_required' => 'Fix ShieldPermissionCatalogue / AuthorizedResource prefixes at source too.',
                            ]);
                        }

                        if (! is_string($identifier) || $identifier === '' || $prefixes === [] || $resourceNames === []) {
                            throw new RuntimeException("Resource {$resource} has no valid Shield identifier/prefixes.");
                        }

                        foreach ($resourceNames as $name) {
                            $this->add($items, $collisions, $name, $resource, 'resource', $panelId);
                        }

                        if ($this->option('debug-permissions')) {
                            Diagnostics::record('iam', 'permissions', 'shield.permission_generation.resource', fn (): array => [
                                'context' => $label,
                                'panel' => $panelId,
                                'resource' => $resource,
                                'identifier' => $identifier,
                                'prefixes' => $prefixes,
                                'names' => $resourceNames,
                            ], 'debug');
                        }
                    } catch (Throwable $exception) {
                        $this->counts['failed']++;

                        if ($this->option('debug-permissions')) {
                            $this->components->error(sprintf('%s / %s: Resource discovery failed for %s (%s).', $label, $panelId, $resource, $exception::class));
                        }
                        ModuleLog::write('iam', 'permissions', 'shield.permission_generation.resource_failed', 'error', [
                            'context' => $label,
                            'resource' => $resource,
                            'exception_class' => $exception::class,
                        ]);
                    }
                }
            }

            if (Utils::isPageTabEnabled()) {
                foreach ($pages as $page) {
                    if ($catalogue->usesCustomAccess($page, 'pages')) {
                        continue;
                    }

                    if (! $this->matchesModule($page)
                        || in_array($page, (array) config('filament-shield.pages.exclude', []), true)) {
                        continue;
                    }

                    // The stock Dashboard and a custom dashboard share the name.
                    // Do not register the framework placeholder twice.
                    if ($page === Dashboard::class) {
                        continue;
                    }
                    $names = $catalogue->definition($page, 'pages');

                    if ($names === null) {
                        throw new RuntimeException("Undeclared page [{$page}]; add its permission definition to module.json.");
                    }

                    foreach ($catalogue->names($names) as $name) {
                        $this->add($items, $collisions, $name, $page, 'page', $panelId);
                    }
                }
            }

            if (Utils::isWidgetTabEnabled()) {
                foreach ($widgets as $widget) {
                    $widgetClass = $widget instanceof WidgetConfiguration ? $widget->widget : $widget;

                    if (! is_string($widgetClass) || $catalogue->usesCustomAccess($widgetClass, 'widgets')
                        || ! $this->matchesModule($widgetClass)
                        || in_array($widgetClass, (array) config('filament-shield.widgets.exclude', []), true)) {
                        continue;
                    }
                    $names = $catalogue->definition($widgetClass, 'widgets');

                    if ($names === null) {
                        throw new RuntimeException("Undeclared widget [{$widgetClass}]; add its permission definition to module.json.");
                    }

                    foreach ($catalogue->names($names) as $name) {
                        $this->add($items, $collisions, $name, $widgetClass, 'widget', $panelId);
                    }
                }
            }

            // Custom permissions are explicitly owned by this panel in module.json.
            // Registration against this panel also ensures the correct guard/DB
            // context; never add a custom key to every panel sharing the guard.
            if (Utils::isCustomPermissionTabEnabled()) {
                foreach ($catalogue->modules() as $moduleKey) {
                    if ($this->option('module') !== null
                        && strcasecmp($moduleKey, (string) $this->option('module')) !== 0
                        && strcasecmp((string) config('insure360-shield.module_namespaces.' . $moduleKey), (string) $this->option('module')) !== 0) {
                        continue;
                    }

                    foreach ($catalogue->customForPanelAndModule($panelId, $moduleKey) as $name) {
                        if (! preg_match('/^[a-zA-Z][a-zA-Z0-9_:]*$/D', $name)) {
                            throw new RuntimeException("Invalid custom permission in module [{$moduleKey}].");
                        }

                        // When an ability is also provided by a registered
                        // Shield surface, retain the surface's ownership.
                        if (isset($items[$name])) {
                            continue;
                        }
                        $this->add($items, $collisions, $name, 'module:' . $moduleKey, 'custom', $panelId);
                    }
                }
            }
        }

        if ($panelsFound === 0) {
            ModuleLog::write('iam', 'permissions', 'shield.permission_generation.no_matching_panels', 'warning', ['context' => $label, 'guard' => $guard]);
        }

        if ($collisions !== []) {
            throw new RuntimeException('Shield permission identifier collisions found; refusing to generate partial/inconsistent permission catalogue.');
        }

        return $items;
    }

    /** @param array<string, array{type:string,class:string,classes:list<string>,panels:list<string>}> $items
     * @param array<string, true> $collisions
     */
    private function add(array &$items, array &$collisions, string $name, string $class, string $type, string $panel): void
    {
        if ($name === '' || $name === '_') {
            throw new RuntimeException("Empty Shield identifier for {$class}.");
        }

        if (! isset($items[$name])) {
            $items[$name] = [
                'type' => $type,
                'class' => $class,
                'classes' => [$class],
                'panels' => [$panel],
            ];

            return;
        }

        $existing = &$items[$name];
        $alreadyRegistered = in_array($class, $existing['classes'], true);

        if (! $alreadyRegistered && ($type !== 'widget' || $existing['type'] !== 'widget')) {
            // Resources and pages must never share a permission with a
            // different component. Keep failing rather than silently granting
            // access to an unrelated resource/page.
            $collisions[$name] = true;
            ModuleLog::write('iam', 'permissions', 'shield.permission_generation.identifier_collision', 'error', [
                'name' => $name,
                'first' => $existing['class'],
                'second' => $class,
                'first_type' => $existing['type'],
                'second_type' => $type,
            ]);

            return;
        }

        if (! $alreadyRegistered) {
            // Shield's HasWidgetShield resolves permissions using the widget's
            // class basename. Widgets with the same basename therefore share
            // one permission by design, across modules and within this guard.
            $existing['classes'][] = $class;
            Diagnostics::record('iam', 'permissions', 'shield.permission_generation.shared_widget', fn (): array => [
                'permission' => $name,
                'widget' => $class,
                'shared_with' => array_values(array_diff($existing['classes'], [$class])),
                'panel' => $panel,
            ], 'debug');
        }

        if (! in_array($panel, $existing['panels'], true)) {
            $existing['panels'][] = $panel;
        }
        unset($existing);
    }

    /** Synchronize the entire guard catalogue, including already existing keys. */
    private function syncSuperAdmin(string $guard, string $permissionModel): void
    {
        $roleModel = app(PermissionRegistrar::class)->getRoleClass();
        $roleName = Utils::getSuperAdminName();

        if (! is_string($roleName) || $roleName === '') {
            throw new RuntimeException('Super Admin role name is missing from Shield configuration.');
        }
        $roles = $roleModel::query()
            ->where('guard_name', $guard)
            ->where('name', $roleName)
            ->get();

        if ($roles->isEmpty()) {
            $roles = collect([$roleModel::query()->firstOrCreate(['name' => $roleName, 'guard_name' => $guard])]);
        }
        $all = $permissionModel::query()->where('guard_name', $guard)->get();

        foreach ($roles as $role) {
            $role->syncPermissions($all);
            Diagnostics::record(
                'iam',
                'permissions',
                'shield.permission_generation.super_admin_sync',
                fn (): array => [
                    'guard' => $guard,
                    'role_id' => $role->getKey(),
                    'role_name' => $roleName,
                    'permission_count' => $all->count(),
                    'assigned_count' => $role->permissions()->count(),
                ],
                'debug'
            );
        }
    }

    /**
     * Rebuild ONE guard atomically within its active database connection.
     * Restore surviving grants on normal roles by name, then grant *all*
     * generated permissions to every Super Admin role for this guard.
     * Never touch other guards, databases or unrelated application records.
     *
     * @param list<string> $names
     */
    private function rebuild(string $guard, array $names, string $permissionModel): void
    {
        $roleModel = app(PermissionRegistrar::class)->getRoleClass();
        $superAdminName = Utils::getSuperAdminName();

        if ($superAdminName === '') {
            throw new RuntimeException('filament-shield.super_admin.name cannot be empty when overriding permissions.');
        }
        DB::transaction(function () use ($guard, $names, $permissionModel, $roleModel, $superAdminName): void {
            $roles = $roleModel::query()->where('guard_name', $guard)->get();
            $previous = [];
            $connection = (new $permissionModel)->getConnection();
            $tables = config('permission.table_names');
            $directGrants = $connection->table($tables['model_has_permissions'] . ' as grants')
                ->join($tables['permissions'] . ' as permissions', 'permissions.id', '=', 'grants.permission_id')
                ->where('permissions.guard_name', $guard)
                ->select('grants.*', 'permissions.name as permission_name')
                ->get();

            foreach ($roles as $role) {
                if ($role->name !== $superAdminName) {
                    $previous[$role->getKey()] = $role->permissions()->pluck('name')->all();
                }
            }

            // Use model deletes to honor package model events and constraints.
            $permissionModel::query()
                ->where('guard_name', $guard)
                ->chunkById(250, static function ($permissions): void {
                    foreach ($permissions as $permission) {
                        $permission->delete();
                    }
                });

            foreach (array_chunk($names, 400) as $part) {
                foreach ($part as $name) {
                    $permissionModel::query()->create(['name' => $name, 'guard_name' => $guard]);
                }
            }

            app(PermissionRegistrar::class)->forgetCachedPermissions();
            $all = $permissionModel::query()->where('guard_name', $guard)->get();
            $byName = $all->keyBy('name');

            foreach ($directGrants as $grant) {
                $permission = $byName->get($grant->permission_name);

                if ($permission === null) {
                    continue;
                }

                $attributes = (array) $grant;
                unset($attributes['permission_name']);
                $attributes['permission_id'] = $permission->getKey();
                $connection->table($tables['model_has_permissions'])->insertOrIgnore($attributes);
            }

            foreach ($roles as $role) {
                if ($role->name === $superAdminName) {
                    $role->syncPermissions($all);
                } else {
                    $retained = collect($previous[$role->getKey()] ?? [])
                        ->filter(
                            static fn (string $name): bool => $byName->has($name)
                        )
                        ->map(static fn (string $name) => $byName->get($name));
                    $role->syncPermissions($retained);
                }
            }

            $superAdmins = $roles->where('name', $superAdminName);

            if ($superAdmins->isEmpty()) {
                $superAdmin = $roleModel::query()->firstOrCreate(['name' => $superAdminName, 'guard_name' => $guard]);
                $superAdmin->syncPermissions($all);
            }
            ModuleLog::write('iam', 'permissions', 'shield.permission_generation.override_completed', 'warning', [
                'guard' => $guard,
                'permissions' => $all->count(),
                'super_admin_role' => $superAdminName,
                'roles_restored' => $roles->count(),
            ]);
        });
    }

    /** Writes only a diagnostic artifact; no application or permission rows change. */
    private function writeInventory(string $relativePath): bool
    {
        $prefix = 'storage/generated/evidence/';

        if (! str_starts_with($relativePath, $prefix)
            || str_contains($relativePath, '..')
            || str_contains($relativePath, '\\')
            || ! preg_match('~\Astorage/generated/evidence/[a-zA-Z0-9_./-]+\.json\z~D', $relativePath)) {
            $this->components->error('Inventory path must be a safe JSON path under storage/generated/evidence/.');

            return false;
        }

        $file = base_path($relativePath);
        $parent = dirname($file);

        try {
            if (! is_dir($parent) && ! mkdir($parent, 0750, true) && ! is_dir($parent)) {
                throw new RuntimeException('Cannot create inventory directory.');
            }

            $payload = json_encode([
                'schema_version' => 1,
                'mode' => 'read_only',
                'description' => 'Registered panel and guard permission inventory; panel/module-filter exclusions are not automatically obsolete grants.',
                'contexts' => $this->inventories,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

            $temporary = tempnam($parent, '.permissions-');

            if ($temporary === false) {
                throw new RuntimeException('Cannot create temporary inventory file.');
            }

            try {
                if (file_put_contents($temporary, $payload . PHP_EOL) === false || ! rename($temporary, $file)) {
                    throw new RuntimeException('Cannot save permission inventory.');
                }
            } finally {
                if (is_file($temporary)) {
                    unlink($temporary);
                }
            }

            $this->components->info("Read-only permission inventory: {$relativePath}");

            return true;
        } catch (Throwable $exception) {
            $this->components->error('Could not write inventory: ' . $exception->getMessage());

            return false;
        }
    }

    private function moduleExists(string $module): bool
    {
        foreach ((array) (is_dir(base_path('Modules')) ? scandir(base_path('Modules')) : []) as $name) {
            if (is_string($name) && strcasecmp($name, $module) === 0
                && is_dir(base_path('Modules/' . $name))) {
                return true;
            }
        }

        return false;
    }

    private function matchesModule(string $class): bool
    {
        $module = $this->option('module');

        if ($module === null || $module === '') {
            return true;
        }
        $parts = explode('\\', $class);

        return count($parts) > 1 && $parts[0] === 'Modules' && strcasecmp($parts[1], (string) $module) === 0;
    }
}
