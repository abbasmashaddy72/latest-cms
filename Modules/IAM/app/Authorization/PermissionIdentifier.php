<?php

declare(strict_types=1);

namespace Modules\IAM\Authorization;

use Illuminate\Support\Str;
use LogicException;
use Modules\Base\Contracts\ResourcePermissionNames;
use ReflectionClass;

class PermissionIdentifier implements ResourcePermissionNames
{
    private array $owners = [];

    public function identifier(string $resource): string
    {
        return $this->forResource($resource);
    }

    public function permission(string $resource, string $prefix): string
    {
        $identifier = $this->forResource($resource);
        $binding = app(ShieldPermissionCatalogue::class)->resourceDefinition($resource);

        if (in_array($prefix, $binding['underscored'] ?? [], true)) {
            $identifier = str_replace('::', '_', $identifier);
        }

        return $prefix . '_' . $identifier;
    }

    public function forResource(string $resource): string
    {
        if (class_exists($resource)) {
            $resource = (new ReflectionClass($resource))->getName();
        }
        $binding = app(ShieldPermissionCatalogue::class)->resourceDefinition($resource);
        $identifier = $binding['identifier'] ?? null;
        $hasOverride = ($binding['scope_identifier'] ?? true) === false;

        if ($identifier === null) {
            foreach (config('insure360-shield.modules', []) as $module) {
                if (isset($module['resources'][$resource])) {
                    $identifier = $module['resources'][$resource]['identifier'];

                    break;
                }
            }
        }
        $identifier ??= Str::snake(Str::beforeLast(class_basename($resource), 'Resource'), '::');

        if (! $hasOverride) {
            $identifier = $this->scopedIdentifier($identifier, $resource);
        }
        $this->assertUniqueIdentifier($identifier, $resource);

        return $identifier;
    }

    private function scopedIdentifier(string $identifier, string $resource): string
    {
        $segments = explode(chr(92), $resource);

        if (($segments[1] ?? null) === 'Portal') {
            $identifier = str_starts_with($identifier, 'portal::') ? $identifier : 'portal::' . $identifier;
        }

        if (in_array('Central', $segments, true)) {
            $identifier = str_starts_with($identifier, 'central::') ? $identifier : 'central::' . $identifier;
        }

        return $identifier;
    }

    private function assertUniqueIdentifier(string $identifier, string $resource): void
    {
        if (! preg_match('/^[a-z][a-z0-9:]*$/D', $identifier)) {
            throw new LogicException('An explicit safe Shield identifier is required.');
        }

        if (isset($this->owners[$identifier]) && $this->owners[$identifier] !== $resource) {
            throw new LogicException('Conflicting resource identifiers require an owned override and grant migration: ' . $this->owners[$identifier] . ' / ' . $resource);
        }

        $this->owners[$identifier] = $resource;
    }
}
