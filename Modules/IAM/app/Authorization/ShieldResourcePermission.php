<?php

declare(strict_types=1);

namespace Modules\IAM\Authorization;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Use the same Shield identifier callback as the permission generator and role UI.
 * This is authorization, not an automatic Super Admin bypass.
 */
final class ShieldResourcePermission
{
    public static function name(string $resource, string $ability): string
    {
        $identifier = app(PermissionIdentifier::class)->forResource($resource);
        $binding = app(ShieldPermissionCatalogue::class)->resourceDefinition($resource);

        if (in_array($ability, $binding['underscored'] ?? [], true)) {
            $identifier = str_replace('::', '_', $identifier);
        }

        return $ability . '_' . $identifier;
    }

    public static function allows(Authenticatable $actor, string $resource, string $ability): bool
    {
        return $actor->can(self::name($resource, $ability));
    }

    /**
     * Policies shared by central and tenant models must use the matching resource.
     */
    public static function allowsForContext(
        Authenticatable $actor,
        string $centralResource,
        string $tenantResource,
        string $ability,
    ): bool {
        return self::allows(
            $actor,
            tenancy()->initialized ? $tenantResource : $centralResource,
            $ability,
        );
    }
}
