<?php

declare(strict_types=1);

namespace Modules\Filament\Resources;

use BezhanSalleh\FilamentShield\Contracts\HasShieldPermissions;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Modules\Base\Contracts\FeatureAccess;
use Modules\Base\Contracts\ModulePermissionCatalogue;
use Modules\Base\Diagnostics\Diagnostics;
use Modules\Base\Models\Concerns\PreservesBusinessHistory;
use Modules\Base\Models\Concerns\RetainsBusinessRecord;
use Modules\Filament\Composition\SurfaceComposer;
use Modules\Security\Diagnostics\AccessDenialLogger;
use Modules\Tenant\Exceptions\ModuleUnavailable;
use Symfony\Component\HttpKernel\Exception\HttpException;
use UnitEnum;

use function Illuminate\Support\enum_value;

/**
 * Shared Shield contract for central resources and tenant EntitledResource descendants.
 * Child resources only override prefixes when behavior genuinely differs.
 */
abstract class AuthorizedResource extends Resource implements HasShieldPermissions
{
    public static function getBreadcrumb(): string
    {
        return static::$breadcrumb ?? (string) static::getNavigationLabel();
    }

    public static function getPermissionPrefixes(): array
    {
        $prefixes = app(ModulePermissionCatalogue::class)->prefixes(static::class);

        return $prefixes !== [] ? $prefixes : (array) config('insure360-shield.resource_defaults', []);
    }

    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        if (in_array(enum_value($action), ['forceDelete', 'forceDeleteAny'], true)
            && in_array(PreservesBusinessHistory::class, class_uses_recursive(static::getModel()), true)) {
            return Response::deny('Business history cannot be permanently deleted.');
        }

        if (in_array(enum_value($action), ['delete', 'deleteAny', 'forceDelete', 'forceDeleteAny'], true)
            && in_array(RetainsBusinessRecord::class, class_uses_recursive(static::getModel()), true)) {
            return Response::deny('Historical records cannot be deleted.');
        }

        return parent::getAuthorizationResponse($action, $record);
    }

    public static function can(string|UnitEnum $action, ?Model $record = null): bool
    {
        $panel = Filament::getCurrentOrDefaultPanel();

        $allowed = $panel !== null && app(SurfaceComposer::class)->allowsClass(static::class, $panel->getId(), 'resource') && Filament::auth()
            ->check() && Gate::getPolicyFor(static::getModel()) !== null && parent::can($action, $record);
        Diagnostics::record(
            Diagnostics::moduleFor(static::class),
            'resources',
            'resource.authorized',
            fn (): array => [
                'class' => static::class,
                'action' => enum_value($action),
                'allowed' => $allowed,
                'result' => $allowed ? 'allowed' : 'denied',
                'panel' => $panel?->getId(),
            ]
        );

        return $allowed;
    }

    /**
     * @throws HttpException
     * @throws AuthorizationException
     */
    public static function authorize(string|UnitEnum $action, ?Model $record = null): ?Response
    {
        if (Filament::auth()->check()
            && ($module = app(FeatureAccess::class)->disabledClass(static::class, 'resource')) !== null) {
            throw new ModuleUnavailable($module);
        }

        if (! static::can($action, $record)) {
            if (Diagnostics::enabled('security', 'diagnostics', 'notice', 'access.reason')) {
                $panel = Filament::getCurrentOrDefaultPanel();

                AccessDenialLogger::reason(request(), 'resource_authorization_failed', [
                    'resource' => static::class,
                    'action' => enum_value($action),
                    'model' => static::getModel(),
                    'surface_allowed' => $panel !== null && app(SurfaceComposer::class)
                        ->allowsClass(static::class, $panel->getId(), 'resource'),
                    'filament_authenticated' => Filament::auth()->check(),
                    'policy_registered' => Gate::getPolicyFor(static::getModel()) !== null,
                ]);
            }

            abort(403);
        }

        return parent::authorize($action, $record);
    }
}
