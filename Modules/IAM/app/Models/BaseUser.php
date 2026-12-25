<?php

declare(strict_types=1);

namespace Modules\IAM\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Jeffgreco13\FilamentBreezy\Traits\TwoFactorAuthenticatable;
use Modules\Base\Models\Concerns\ConfiguresModelActivity;
use Modules\Base\Models\Concerns\PreservesBusinessHistory;
use Modules\IAM\Authorization\ActorBoundary;
use Modules\IAM\Models\Concerns\AuditsGrantMutation;
use Rappasoft\LaravelAuthenticationLog\Traits\AuthenticationLoggable;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Permission\Traits\HasRoles;
use Yebor974\Filament\RenewPassword\Contracts\RenewPasswordContract;
use Yebor974\Filament\RenewPassword\Traits\RenewPassword;

abstract class BaseUser extends Authenticatable implements FilamentUser, MustVerifyEmail, RenewPasswordContract
{
    use AuditsGrantMutation;
    use AuthenticationLoggable;
    use ConfiguresModelActivity;
    use HasRoles {
        assignRole as protected assignRoleWithoutAudit;
        removeRole as protected removeRoleWithoutAudit;
        syncRoles as protected syncRolesWithoutAudit;
        givePermissionTo as protected givePermissionToWithoutAudit;
        revokePermissionTo as protected revokePermissionToWithoutAudit;
        syncPermissions as protected syncPermissionsWithoutAudit;
    }
    use Notifiable;
    use PreservesBusinessHistory;
    use RenewPassword;
    use TwoFactorAuthenticatable;

    /** Central and Tenant actors deliberately share users schemas on separate connections. */
    protected $table = 'users';

    protected bool $isCreatedBy = true;

    protected $fillable = [
        'name',
        'email',
        'email_verified_at',
        'password',
        'is_active',
        'last_renew_password_at',
        'force_renew_password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    private ?string $authorizationTenantId = null;

    protected function casts(): array
    {
        return [
            'theme_preferences' => 'array',
            'look_and_feel' => 'string',
            'email_verified_at' => 'datetime:Y-m-d H:i:s',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_renew_password_at' => 'datetime:Y-m-d H:i:s',
            'force_renew_password' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        $capture = static function (BaseUser $user): void {
            $user->authorizationTenantId = $user instanceof TenantUser && tenancy()->initialized ? (string) tenant()->getTenantKey() : null;
        };
        static::retrieved($capture);
        static::creating($capture);
        static::created($capture);
        static::saved(static fn (BaseUser $user) => app(ActorBoundary::class)->forgetActor($user));
        static::deleted(static fn (BaseUser $user) => app(ActorBoundary::class)->forgetActor($user));
        static::restored(static fn (BaseUser $user) => app(ActorBoundary::class)->forgetActor($user));
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return app(ActorBoundary::class)->allows($this) && ($this instanceof CentralUser ? $panel->getAuthGuard() === 'web' : $panel->getAuthGuard() === 'tenant');
    }

    public function authorizationTenantId(): ?string
    {
        return $this->authorizationTenantId;
    }

    public function save(array $options = []): bool
    {
        return $this->getConnection()
            ->transaction(fn (): bool => parent::save($options));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logExcept([
                'password',
                'remember_token',
                'two_factor_secret',
                'two_factor_recovery_codes',
            ])
            ->logOnlyDirty()->dontLogEmptyChanges();
    }

    public function getCustomSessionComponentAttribute(): ?string
    {
        return null;
    }

    public function assignRole(...$roles): static
    {
        return $this->auditGrantMutation(fn () => $this->assignRoleWithoutAudit(...$roles));
    }

    public function removeRole($role): static
    {
        return $this->auditGrantMutation(fn () => $this->removeRoleWithoutAudit($role));
    }

    public function syncRoles(...$roles): static
    {
        return $this->auditGrantMutation(fn () => $this->syncRolesWithoutAudit(...$roles));
    }

    public function givePermissionTo(...$permissions): static
    {
        return $this->auditGrantMutation(fn () => $this->givePermissionToWithoutAudit(...$permissions));
    }

    public function revokePermissionTo($permission): static
    {
        return $this->auditGrantMutation(fn () => $this->revokePermissionToWithoutAudit($permission));
    }

    public function syncPermissions(...$permissions): static
    {
        return $this->auditGrantMutation(fn () => $this->syncPermissionsWithoutAudit(...$permissions));
    }

    protected function grantAuthorizationContextId(): ?string
    {
        return $this->authorizationTenantId();
    }

    protected function shouldLogActivity(): bool
    {
        return true;
    }
}
