<?php

declare(strict_types=1);

namespace Modules\Developer\Services;

use Filament\Facades\Filament;
use Illuminate\Routing\Router;
use Modules\Base\Modules\ModuleRegistry;
use Modules\Filament\Support\PanelIds;
use Modules\IAM\Models\TenantUser;
use Modules\Tenant\Enums\ProvisioningStatusEnum;
use Modules\Tenant\Models\Tenant;
use Modules\Tenant\Services\ModuleManager;

final readonly class BrowserTestInventory
{
    public function __construct(private ModuleRegistry $modules, private Router $router) {}

    public function export(): array
    {
        $definitions = $this->modules->all();
        $modules = [];

        foreach ($this->modules->installationOrder(array_keys($definitions)) as $key) {
            $module = $definitions[$key];
            $modules[] = [
                'key' => $key,
                'name' => $module->moduleName,
                'requires' => $module->requires,
                'dependencies' => $module->dependencies,
                'optional' => $module->optional,
                'contexts' => $module->contexts,
            ];
        }
        $panels = [];

        foreach (Filament::getPanels() as $id => $panel) {
            $routes = [];

            foreach ($this->router->getRoutes() as $route) {
                $name = $route->getName();

                if (! is_string($name) || ! str_starts_with($name, 'filament.' . $id . '.') || ! in_array('GET', $route->methods(), true)) {
                    continue;
                }
                $action = $route->getActionName();
                $owner = 'application';

                foreach ($definitions as $module) {
                    if ($module->moduleName && str_starts_with($action, 'Modules\\' . $module->moduleName . '\\')) {
                        $owner = $module->key;

                        break;
                    }
                }
                $routes[] = [
                    'name' => $name,
                    'uri' => '/' . ltrim($route->uri(), '/'),
                    'domain' => $route->getDomain(),
                    'module' => $owner,
                    'action' => $action,
                    'requires_record' => str_contains($route->uri(), '{'),
                    'authentication' => str_contains($name, '.auth.'),
                ];
            }
            $panels[] = [
                'id' => $id,
                'path' => '/' . trim($panel->getPath(), '/'),
                'guard' => $panel->getAuthGuard(),
                'guard_note' => $id === 'cms' ? 'Resolved per host; web centrally and tenant on a tenant host.' : null,
                'routes' => $routes,
            ];
        }

        return [
            'schema_version' => 1,
            'application_environment' => config('app.env'),
            'diagnostics' => [
                'enabled' => config('diagnostics.enabled') === true,
                'browser' => config('diagnostics.browser.enabled') === true,
                'level' => config('diagnostics.level'),
                'log_channel' => config('logging.default'),
                'debug_file_logging' => $this->debugFileLogging((string) config('logging.default')),
            ],
            'modules' => $modules,
            'panels' => $panels,
            'tenant_contexts' => $this->tenantContexts(),
            'coverage_note' => 'Route registration is inventory only. The browser discovers actor-visible navigation on each actual host.',
        ];
    }

    private function tenantContexts(): array
    {
        if (! app()->environment('local')) {
            return [];
        }

        return Tenant::query()
            ->where('is_active', true)
            ->where('provisioning_status', ProvisioningStatusEnum::Ready->value)
            ->with(['domains', 'subscriptions' => fn ($query) => $query->activeAndNotExpired()->with('plan')])
            ->get()
            ->map(function (Tenant $tenant): array {
                $subscription = $tenant->subscriptions->sortByDesc('start_date')->first();
                $plan = $subscription?->plan;
                $domains = $tenant->domains->pluck('domain')
                    ->filter()
                    ->values()
                    ->all();
                $moduleStatuses = app(ModuleManager::class)->statusOverview($tenant);
                $enabledModules = collect($moduleStatuses)
                    ->where('status', 'enabled')
                    ->pluck('key')
                    ->values()
                    ->all();
                $tenantAccess = $tenant->run(function (): array {
                    $users = TenantUser::query()
                        ->where('is_active', true)
                        ->with('roles.permissions')
                        ->orderBy('id')
                        ->get(['id', 'email']);
                    $roles = $users->flatMap(fn (TenantUser $user) => $user->roles)->unique('id')->values();
                    $findUser = fn (callable $matches) => $users->first(fn (TenantUser $user) => $user->roles->contains(fn ($role) => $matches($role->name)));
                    $admin = $findUser(fn (string $role): bool => strtolower($role) === 'super admin');
                    $customer = $findUser(fn (string $role): bool => str_contains(strtolower($role), 'customer'));
                    $subAgent = $findUser(fn (string $role): bool => preg_match('/sub[\s_-]*agent/i', $role) === 1);
                    $identity = static fn (?TenantUser $user, string $role): ?array => $user ? [
                        'id' => (int) $user->id,
                        'email' => $user->email,
                        'role' => $role,
                    ] : null;

                    return [
                        'user_count' => $users->count(),
                        'roles' => $roles
                            ->pluck('name')
                            ->unique()
                            ->sort()
                            ->values()
                            ->all(),
                        'permissions' => $roles
                            ->flatMap(fn ($role) => $role->permissions->pluck('name'))
                            ->unique()
                            ->sort()
                            ->values()
                            ->all(),
                        'test_identities' => [
                            'tenant' => $identity($admin, 'Super Admin'),
                            'customer' => $identity($customer, $customer?->roles->firstWhere('name', 'Customer')?->name ?? 'Customer'),
                            'sub-agent' => $identity($subAgent, $subAgent?->roles->first(fn ($role) => preg_match('/sub[\s_-]*agent/i', $role->name))?->name ?? 'Sub Agent'),
                        ],
                    ];
                });

                return [
                    'key' => hash('sha256', (string) $tenant->getTenantKey()),
                    'domains' => $domains,
                    'plan' => $plan?->title,
                    'plan_modules' => array_values(array_unique((array) ($plan?->enabled_modules ?? []))),
                    'enabled_modules' => $enabledModules,
                    'module_statuses' => $moduleStatuses,
                    'available_panels' => array_values(array_filter([
                        $tenant->hasPanel(PanelIds::TENANT) ? PanelIds::TENANT : null,
                        in_array('cms', $enabledModules, true) ? 'cms-tenant' : null,
                        $tenantAccess['test_identities']['customer'] ? 'customer' : null,
                        $tenantAccess['test_identities']['sub-agent'] ? 'sub-agent' : null,
                    ])),
                    'user_count' => $tenantAccess['user_count'],
                    'roles' => $tenantAccess['roles'],
                    'permissions' => $tenantAccess['permissions'],
                    'test_identities' => $tenantAccess['test_identities'],
                ];
            })->values()
            ->all();
    }

    private function debugFileLogging(string $name, array $visited = []): bool
    {
        if (in_array($name, $visited, true)) {
            return false;
        }
        $channel = (array) config('logging.channels.' . $name, []);

        if (($channel['driver'] ?? null) === 'stack') {
            foreach ((array) ($channel['channels'] ?? []) as $child) {
                if ($this->debugFileLogging((string) $child, [...$visited, $name])) {
                    return true;
                }
            }

            return false;
        }

        return in_array($channel['driver'] ?? null, ['daily', 'single'], true)
            && ($channel['level'] ?? null) === 'debug'
            && dirname((string) ($channel['path'] ?? '')) === storage_path('logs');
    }
}
