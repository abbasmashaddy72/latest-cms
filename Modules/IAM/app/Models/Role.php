<?php

declare(strict_types=1);

namespace Modules\IAM\Models;

use Illuminate\Database\Eloquent\Collection;
use Modules\Base\Models\Concerns\CapturesAuthorizationContext;
use Modules\IAM\Models\Concerns\AuditsGrantMutation;

/**
 * @property string|null $authorization_version
 * @property-read Collection<int, Permission> $permissions
 */
class Role extends \Spatie\Permission\Models\Role
{
    use AuditsGrantMutation;
    use CapturesAuthorizationContext;

    public function givePermissionTo(...$permissions): static
    {
        return $this->auditGrantMutation(fn () => parent::givePermissionTo(...$permissions));
    }

    public function syncPermissions(...$permissions): static
    {
        return $this->auditGrantMutation(fn () => parent::syncPermissions(...$permissions));
    }

    public function revokePermissionTo($permission): static
    {
        return $this->auditGrantMutation(fn () => parent::revokePermissionTo($permission));
    }

    protected function grantAuthorizationContextId(): ?string
    {
        return $this->authorizationContextId();
    }
}
