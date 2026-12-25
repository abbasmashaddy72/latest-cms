<?php

declare(strict_types=1);

namespace Modules\IAM\Console;

use BezhanSalleh\FilamentShield\Support\Utils;
use Filament\Facades\Filament;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\Widgets\WidgetConfiguration;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Gate;
use Modules\Base\Contracts\ContextProvider;
use Modules\Base\Contracts\ModuleAccess;
use Modules\Base\Diagnostics\ModuleLog;
use Modules\IAM\Authorization\PermissionIdentifier;
use Modules\IAM\Authorization\ShieldPermissionCatalogue;
use Modules\IAM\Contracts\ExternalGrantPolicy;
use Modules\Tenant\Filament\Resources\EntitledResource;
use Modules\Tenant\Models\Tenant;
use Modules\Tenant\Services\TenantContext;
use ReflectionClass;
use Spatie\Permission\PermissionRegistrar;
use Throwable;

/**
 * Read-only, bulk Filament access audit. It diagnoses probable 403 causes
 * without impersonating users, making HTTP requests, or granting permissions.
 */
class AuditFilamentAccess extends Command
{
    protected $signature = 'permissions:audit-access
        {--scope=central : central, tenant or all}
        {--tenant= : Audit a single tenant ID}
        {--panel= : Restrict to a registered panel}
        {--json : Save a JSON report in storage/logs}
        {--sync : Incrementally generate missing Shield permissions and refresh Super Admin grants before audit}
        {--strict : Exit with failure when any issue is found}';

    protected $description = 'Audit every registered Filament resource/page/widget for missing policies, Shield permissions, Super Admin grants and module availability';

    /** @var list<array<string, mixed>> */
    private array $issues = [];

    /** @var list<array<string, mixed>> */
    private array $excluded = [];

    /** @var array<string, int> */
    private array $totals = [
        'panels' => 0,
        'resources' => 0,
        'pages' => 0,
        'widgets' => 0,
        'permission_keys' => 0,
    ];

    public function handle(): int
    {
        $this->issues = [];
        $this->excluded = [];
        $this->totals = array_fill_keys(array_keys($this->totals), 0);
        $scope = (string) $this->option('scope');
        $tenantId = $this->option('tenant');
        $panelId = $this->option('panel');

        if (! in_array($scope, ['central', 'tenant', 'all'], true)
            || ($tenantId !== null && $scope === 'central')
            || ($panelId !== null && ! isset(Filament::getPanels()[$panelId]))) {
            $this->error('Invalid scope/tenant/panel.');

            return self::INVALID;
        }

        if (in_array($panelId, ['customer', 'sub-agent'], true)) {
            $this->info('The selected external Portal panel does not use Shield permissions.');

            return self::SUCCESS;
        }

        if ($this->option('sync')) {
            $arguments = ['--scope' => $scope];

            if ($tenantId !== null) {
                $arguments['--tenant'] = $tenantId;
            }

            if ($panelId !== null) {
                $arguments['--panel'] = $panelId;
            }

            if ($this->call('permissions:generate', $arguments) !== self::SUCCESS) {
                $this->error('Incremental synchronization failed. Audit aborted.');

                return self::FAILURE;
            }
        }

        if ($scope !== 'tenant') {
            $this->scanContext('central', null);
        }

        if ($scope !== 'central') {
            if ($tenantId !== null) {
                $tenant = Tenant::query()->whereKey($tenantId)->first();

                if ($tenant === null) {
                    $this->error('Tenant not found.');

                    return self::INVALID;
                }
                $this->scanContext('tenant:' . $tenant->getTenantKey(), $tenant);
            } else {
                Tenant::query()
                    ->chunkById(50, function ($tenants): void {
                        foreach ($tenants as $tenant) {
                            $this->scanContext('tenant:' . $tenant->getTenantKey(), $tenant);
                        }
                    });
            }
        }

        $rows = [];

        foreach ($this->issues as $issue) {
            $rows[] = [
                $issue['context'],
                $issue['panel'],
                $issue['kind'],
                class_basename((string) $issue['component']),
                $issue['code'],
                $issue['detail'],
            ];
        }

        if ($rows !== []) {
            $this->table(['Context', 'Panel', 'Kind', 'Component', 'Problem', 'Detail'], $rows);
        }
        $this->table(['Panels', 'Resources', 'Pages', 'Widgets', 'Checked keys', 'Issues'], [[
            ...array_values($this->totals),
            count($this->issues),
        ]]);
        $this->components->info(count($this->excluded) . ' expected module denials recorded separately from permission defects.');

        if ($this->option('json')) {
            $path = storage_path('logs/insure360-permission-access-audit.json');
            $result = file_put_contents($path, json_encode([
                'generated_at' => now()->toIso8601String(),
                'totals' => $this->totals,
                'issues' => $this->issues,
                'expected_denials' => $this->excluded,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

            if ($result === false) {
                $this->error('Could not write JSON report.');

                return self::FAILURE;
            }
            $this->info('Report: ' . $path);
        }

        if ($this->option('strict') && $this->issues !== []) {
            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function scanContext(string $label, ?Tenant $tenant): void
    {
        $scan = function () use ($label, $tenant): void {
            $registrar = app(PermissionRegistrar::class);
            $registrar->forgetCachedPermissions();

            try {
                foreach (Filament::getPanels() as $registered) {
                    if ($this->option('panel') !== null && $registered->getId() !== $this->option('panel')) {
                        continue;
                    }
                    $panel = $registered;
                    // Portal guards use native grants instead of IAMPlugin.
                    $guards = $tenant === null ? ['web'] : ['tenant', 'customer', 'sub_agent'];

                    foreach ($guards as $guard) {
                        // CMS uses a shared panel with context-specific guard.
                        if ($panel
                            ->getId() === 'cms' && in_array($guard, ['web', 'tenant'], true)) {
                            $panel = clone $registered;
                            $panel
                                ->authGuard($guard);
                        } else {
                            $panel = $registered;
                        }

                        if ($panel
                            ->getAuthGuard() !== $guard) {
                            continue;
                        }

                        if (in_array($guard, ['customer', 'sub_agent'], true)) {
                            $this->scanExternalPanel($label, $panel, $guard);
                        } else {
                            $this->scanPanel($label, $panel, $guard);
                        }
                    }
                }
            } finally {
                $registrar->forgetCachedPermissions();
            }
        };

        if ($tenant !== null) {
            app(TenantContext::class)->run($tenant, fn () => $scan());
        } else {
            app(TenantContext::class)->central($scan);
        }
    }

    private function scanPanel(string $context, Panel $panel, string $guard): void
    {
        $panelId = $panel->getId();
        $this->totals['panels']++;
        $registrar = app(PermissionRegistrar::class);
        $permissionModel = $registrar->getPermissionClass();
        $roleModel = $registrar->getRoleClass();
        $present = array_fill_keys($permissionModel::query()
            ->where('guard_name', $guard)
            ->pluck('name')
            ->all(), true);
        $superAdminName = Utils::getSuperAdminName();
        $superAdmin = $roleModel::query()
            ->where('guard_name', $guard)
            ->where('name', $superAdminName)
            ->first();

        if ($superAdmin === null) {
            $this->issue($context, $panelId, 'guard', $guard, 'missing_super_admin_role', $superAdminName);
        }
        $granted = $superAdmin
            ? array_fill_keys($superAdmin->permissions()->pluck('name')->all(), true)
            : [];
        $catalogue = app(ShieldPermissionCatalogue::class);

        foreach ($panel->getResources() as $resource) {
            $this->totals['resources']++;

            try {
                $model = $resource::getModel();
                $policy = Gate::getPolicyFor($model);

                if ($policy === null) {
                    $this->issue($context, $panelId, 'resource', $resource, 'missing_model_policy', $model);
                } elseif (! method_exists($policy, 'viewAny')) {
                    $this->issue($context, $panelId, 'resource', $resource, 'missing_viewAny_method', $policy::class);
                } else {
                    $this->checkPolicyLiterals($context, $panelId, $resource, $policy, $present);
                }

                // Do not audit Shield abilities excluded by this panel's generator.
                if (Utils::isResourceTabEnabled() && ! $catalogue->usesCustomAccess($resource, 'resources')
                    && ! in_array($resource, (array) config('filament-shield.resources.exclude', []), true)) {
                    $identifier = app(PermissionIdentifier::class)->forResource($resource);
                    $resolution = $catalogue->registeredResourcePermissions(
                        $resource,
                        $identifier,
                        $catalogue->runtimeResourcePrefixes($resource),
                    );

                    if ($identifier === '' || $resolution['prefixes'] === [] || $resolution['names'] === []) {
                        $this->issue($context, $panelId, 'resource', $resource, 'empty_shield_identifier_or_prefixes', (string) $identifier);
                    }

                    foreach ($resolution['names'] as $name) {
                        $this->checkKey($context, $panelId, 'resource', $resource, $guard, $name, $present, $granted, $superAdmin !== null);
                    }
                }

                if (is_subclass_of($resource, EntitledResource::class)) {
                    $ref = new ReflectionClass($resource);
                    $property = $ref->getProperty('requiredModule');
                    $module = $property->getValue();
                    $decision = app(ModuleAccess::class)->decide($module, app(ContextProvider::class)->current());

                    if (! $decision->allowed()) {
                        $this->excluded[] = [
                            'context' => $context,
                            'panel' => $panelId,
                            'component' => $resource,
                            'module' => $module,
                            'reason' => $decision->reason,
                        ];
                    }
                }
            } catch (Throwable $exception) {
                $this->issue($context, $panelId, 'resource', $resource, 'audit_error', $exception::class . ': ' . $exception->getMessage());
            }
        }

        if (Utils::isPageTabEnabled()) {
            foreach ($panel->getPages() as $page) {
                if ($page === Dashboard::class
                    || (in_array($page, (array) config('filament-shield.pages.exclude', []), true) && ! $catalogue->usesCustomAccess($page, 'pages'))) {
                    continue;
                }
                $this->totals['pages']++;

                if ($catalogue->usesCustomAccess($page, 'pages')) {
                    foreach (config('insure360-shield.custom_access_surfaces.pages.' . $page, []) as $name) {
                        $this->checkKey($context, $panelId, 'page', $page, $guard, $name, $present, $granted, $superAdmin !== null);
                    }

                    continue;
                }
                $declared = $catalogue->definition($page, 'pages');
                $names = $declared === null
                    ? [config('filament-shield.pages.prefix', 'page') . '_' . class_basename($page)]
                    : $catalogue->names($declared);

                foreach ($names as $name) {
                    $this->checkKey($context, $panelId, 'page', $page, $guard, $name, $present, $granted, $superAdmin !== null);
                }
            }
        }

        $checkedWidgetPermissions = [];

        if (Utils::isWidgetTabEnabled()) {
            $widgets = array_unique(array_map(
                static fn (string|WidgetConfiguration $widget): string => $widget instanceof WidgetConfiguration ? $widget->widget : $widget,
                [...$panel->getWidgets(), ...array_keys($catalogue->widgetDefinitionsForPanel($panelId))],
            ));

            foreach ($widgets as $widget) {
                $class = $widget instanceof WidgetConfiguration ? $widget->widget : $widget;

                if (! is_string($class)
                    || (in_array($class, (array) config('filament-shield.widgets.exclude', []), true) && ! $catalogue->usesCustomAccess($class, 'widgets'))) {
                    continue;
                }
                $this->totals['widgets']++;
                $declared = $catalogue->definition($class, 'widgets');
                $names = match (true) {
                    $catalogue->usesCustomAccess($class, 'widgets') => config('insure360-shield.custom_access_surfaces.widgets.' . $class, []),
                    $declared !== null => $catalogue->names($declared),
                    default => [config('filament-shield.widgets.prefix', 'widget') . '_' . class_basename($class)],
                };

                foreach ($names as $name) {
                    if (isset($checkedWidgetPermissions[$name])) {
                        // Shared widget keys have a single permission per guard and panel.
                        continue;
                    }
                    $checkedWidgetPermissions[$name] = true;
                    $this->checkKey($context, $panelId, 'widget', $class, $guard, $name, $present, $granted, $superAdmin !== null);
                }
            }
        }

        // Custom permissions are panel-owned in module.json. Verify them in
        // the same guard/DB, rather than assuming all permissions are CRUD.
        if (Utils::isCustomPermissionTabEnabled()) {
            foreach ($catalogue->customForPanel($panelId) as $name) {
                $this->checkKey($context, $panelId, 'custom', 'module.json', $guard, $name, $present, $granted, $superAdmin !== null);
            }
        }
    }

    private function scanExternalPanel(string $context, Panel $panel, string $guard): void
    {
        $panelId = $panel->getId();
        $this->totals['panels']++;

        if (! app()->bound(ExternalGrantPolicy::class)) {
            $this->issue($context, $panelId, 'guard', $guard, 'missing_external_grant_policy', ExternalGrantPolicy::class);

            return;
        }

        $expected = app(ExternalGrantPolicy::class)->permissions($guard);
        $permissionModel = app(PermissionRegistrar::class)->getPermissionClass();
        $present = array_fill_keys($permissionModel::query()
            ->where('guard_name', $guard)
            ->pluck('name')
            ->all(), true);

        foreach ($expected as $name) {
            $this->checkKey($context, $panelId, 'external', ExternalGrantPolicy::class, $guard, $name, $present, [], false);
        }

        foreach ($panel->getResources() as $resource) {
            $this->totals['resources']++;

            try {
                $policy = Gate::getPolicyFor($resource::getModel());

                if ($policy === null || ! method_exists($policy, 'viewAny')) {
                    $this->issue($context, $panelId, 'resource', $resource, 'missing_external_model_policy', $resource::getModel());
                }
            } catch (Throwable $exception) {
                $this->issue($context, $panelId, 'resource', $resource, 'audit_error', $exception::class . ': ' . $exception->getMessage());
            }
        }

        $this->totals['pages'] += count($panel->getPages());
        $this->totals['widgets'] += count($panel->getWidgets());
    }

    /** Detect literal Shield-like strings in policy source that have no permission row. */
    private function checkPolicyLiterals(string $context, string $panel, string $resource, object $policy, array $present): void
    {
        $file = (new ReflectionClass($policy))->getFileName();

        if (! is_string($file) || ! is_file($file)) {
            return;
        }
        $source = file_get_contents($file);

        if (! is_string($source)) {
            return;
        }
        preg_match_all('/(?:->can|->hasPermissionTo|::authorize|::check)\\s*\\(\\s*[\\\'\"]((?:view|create|update|delete|restore|force_delete|replicate|reorder)(?:_[a-z]+)*_[^\\\'\"]+)[\\\'\"]/', $source, $matches);

        foreach (array_unique($matches[1]) as $name) {
            if (! isset($present[$name])) {
                $this->issue($context, $panel, 'resource', $resource, 'legacy_policy_permission', $policy::class . ' checks ' . $name);
            }
        }
    }

    private function checkKey(string $context, string $panel, string $kind, string $component, string $guard, string $name, array $present, array $granted, bool $roleExists): void
    {
        $this->totals['permission_keys']++;

        if (! isset($present[$name])) {
            $this->issue($context, $panel, $kind, $component, 'missing_permission', $guard . ':' . $name);
        }

        if ($roleExists && isset($present[$name]) && ! isset($granted[$name])) {
            $this->issue($context, $panel, $kind, $component, 'missing_super_admin_grant', $guard . ':' . $name);
        }
    }

    private function issue(string $context, string $panel, string $kind, string $component, string $code, string $detail): void
    {
        $issue = compact('context', 'panel', 'kind', 'component', 'code', 'detail');
        $this->issues[] = $issue;
        ModuleLog::write('iam', 'permissions', 'insure360.permission_access_audit.issue', 'warning', $issue);
    }
}
