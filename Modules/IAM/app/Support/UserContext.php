<?php

declare(strict_types=1);

namespace Modules\IAM\Support;

use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;
use Modules\IAM\Models\BaseUser;
use Modules\IAM\Models\CentralUser;
use Modules\IAM\Models\TenantUser;
use Spatie\Permission\Models\Role;

class UserContext
{
    public static function isTenant(): bool
    {
        if (function_exists('tenancy') && tenancy()->initialized) {
            return true;
        }

        return Filament::getCurrentOrDefaultPanel()?->getAuthGuard() === 'tenant';
    }

    public static function isCentral(): bool
    {
        return ! self::isTenant();
    }

    public static function guard(): string
    {
        return Filament::getCurrentOrDefaultPanel()?->getAuthGuard() ?? (self::isTenant() ? 'tenant' : 'web');
    }

    /**
     * @return class-string<BaseUser>
     */
    public static function model(): string
    {
        return self::isTenant() ? TenantUser::class : CentralUser::class;
    }

    /**
     * @return class-string<Role>
     */
    public static function roleModel(): string
    {
        return config('permission.models.role', Role::class);
    }

    /**
     * @return Builder<BaseUser>
     */
    public static function query(): Builder
    {
        $model = self::model();

        return $model::query();
    }

    public static function cacheKey(string $key): string
    {
        if (! self::isTenant()) {
            return "user_management.central.{$key}";
        }
        $tenantId = tenant()?->getTenantKey() ?? 'unknown';

        return "user_management.tenant.{$tenantId}.{$key}";
    }
}
