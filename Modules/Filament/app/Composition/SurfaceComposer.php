<?php

declare(strict_types=1);

namespace Modules\Filament\Composition;

use Modules\Base\Contracts\ActorAuthorizer;
use Modules\Base\Contracts\ContextProvider;
use Modules\Base\Contracts\FeatureAccess;
use Modules\Base\Contracts\ModuleAccess;
use Modules\Base\DTOs\ExecutionContext;
use Modules\Base\Modules\ModuleRegistry;
use Modules\Base\Modules\SurfaceDefinition;
use Modules\Security\Diagnostics\AccessDenialLogger;
use Modules\Tenant\Exceptions\ModuleUnavailable;

readonly class SurfaceComposer
{
    public function __construct(private ModuleRegistry $modules, private ModuleAccess $access, private ActorAuthorizer $authorizer, private ContextProvider $contexts) {}

    /** @return array<string, array{owner: string, definition: SurfaceDefinition}> */
    public function eligible(string $panel, ?string $kind = null, ?string $onlyId = null): array
    {
        $context = $this->contexts->current();
        $result = [];

        foreach ($this->modules->all() as $module) {
            $available = null;

            foreach ($module->surfaces as $surface) {
                if (($onlyId !== null && $surface->key !== $onlyId) || ($kind !== null && $surface->kind !== $kind) || ! $this->matchesContextAndPanel($surface, $context, $panel)) {
                    continue;
                }

                // Do not resolve module access for unrelated surfaces or modules.
                $available ??= $this->access->decide($module->key, $context)->allowed();

                if (! $available) {
                    break;
                }

                if (! app(FeatureAccess::class)->enabled($module->key, $surface->key)
                    || ! $this->hasPermissions($surface, $context)) {
                    continue;
                }

                $result[$surface->key] = ['owner' => $module->key, 'definition' => $surface];
            }
        }

        return $result;
    }

    public function authorize(string $id, string $panel): SurfaceDefinition
    {
        $surface = $this->eligible($panel, onlyId: $id)[$id]['definition'] ?? null;

        if ($surface === null) {
            // Report a disabled feature only when the actor could otherwise
            // access that surface; never disclose availability past a failed permission gate.
            $context = $this->contexts->current();

            foreach ($this->modules->all() as $module) {
                foreach ($module->surfaces as $candidate) {
                    if ($candidate->key !== $id || ! $this->matchesContextAndPanel($candidate, $context, $panel)
                        || ! $this->hasPermissions($candidate, $context)
                        || ! $this->access->decide($module->key, $context)->allowed()) {
                        continue;
                    }

                    if (! app(FeatureAccess::class)->enabled($module->key, $candidate->key)) {
                        throw new ModuleUnavailable($module->key);
                    }
                }
            }

            AccessDenialLogger::reason(request(), 'module_surface_unavailable', [
                'surface_id' => $id,
                'panel_id' => $panel,
                'execution_scope' => $this->contexts->current()->scope(),
            ]);

            abort(403, 'This module surface is unavailable.');
        }

        return $surface;
    }

    public function allowsClass(string $class, string $panel, string $kind): bool
    {
        // Application/vendor classes have no module owner; preserve existing behavior.
        if (! str_starts_with($class, 'Modules\\')) {
            return true;
        }

        $parts = explode('\\', $class, 3);

        if (count($parts) !== 3 || $parts[1] === '' || $parts[2] === '') {
            return false;
        }

        // Only a matching owner needs a context or entitlement check. Filament
        // invokes canAccess()/can() for many classes while building navigation.
        foreach ($this->modules->all() as $module) {
            if ($module->moduleName !== $parts[1]) {
                continue;
            }

            $context = $this->contexts->current();

            if (! in_array($context->scope(), $module->contexts, true)) {
                return false;
            }

            $declared = false;
            $matching = [];

            foreach ($module->surfaces as $surface) {
                if ($surface->implementation !== $class || $surface->kind !== $kind) {
                    continue;
                }

                $declared = true;

                if ($this->matchesContextAndPanel($surface, $context, $panel)) {
                    $matching[] = $surface;
                }
            }

            // A declared surface must satisfy its own panel and context rules;
            // it cannot fall through to the module-level compatibility rule.
            if ($declared && $matching === []) {
                return false;
            }

            if (! $this->access->decide($module->key, $context)->allowed()) {
                return false;
            }

            // Existing modules may contain resources that predate surface
            // declarations; their module-context fallback is retained.
            if (! $declared) {
                return app(FeatureAccess::class)->allowsClass($module->key, $class, $kind);
            }

            foreach ($matching as $surface) {
                if (app(FeatureAccess::class)->allowsClass($module->key, $class, $kind)
                    && $this->hasPermissions($surface, $context)) {
                    return true;
                }
            }

            return false;
        }

        // Unknown module namespaces must never inherit the vendor fallback.
        return false;
    }

    private function matchesContextAndPanel(SurfaceDefinition $surface, ExecutionContext $context, string $panel): bool
    {
        return in_array($context->scope(), $surface->contexts, true)
            && ($surface->panels === [] || in_array($panel, $surface->panels, true));
    }

    private function hasPermissions(SurfaceDefinition $surface, ExecutionContext $context): bool
    {
        foreach ($surface->permissions as $permission) {
            if (! $this->authorizer->allows($permission, $context)) {
                return false;
            }
        }

        return true;
    }
}
