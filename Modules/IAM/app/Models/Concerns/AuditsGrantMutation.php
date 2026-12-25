<?php

declare(strict_types=1);

namespace Modules\IAM\Models\Concerns;

use Closure;
use Illuminate\Support\Str;
use Modules\Base\Contracts\ContextProvider;
use Modules\Base\Contracts\SensitiveOperationAudit;
use Modules\IAM\Models\Role;

trait AuditsGrantMutation
{
    private bool $grantMutationInProgress = false;

    abstract protected function grantAuthorizationContextId(): ?string;

    protected function auditGrantMutation(Closure $mutation): mixed
    {
        if ($this->grantMutationInProgress) {
            return $mutation();
        }
        abort_unless($this->exists && $this->grantAuthorizationContextId() === app(ContextProvider::class)->current()->tenantId, 403);

        return $this->getConnection()->transaction(function () use ($mutation): mixed {
            $audit = app(SensitiveOperationAudit::class);
            $receipt = $audit->before('permission.changed', $this);
            $this->grantMutationInProgress = true;

            try {
                $this->newQuery()
                    ->whereKey($this->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();
                $result = $mutation();

                if ($this instanceof Role) {
                    $version = (string) Str::uuid();
                    $this->newQuery()->whereKey($this->getKey())->update(['authorization_version' => $version]);
                    $this->setAttribute('authorization_version', $version)->syncOriginalAttribute('authorization_version');
                }
                $audit->completed('permission.changed', $this, $receipt);

                return $result;
            } finally {
                $this->grantMutationInProgress = false;
            }
        });
    }
}
