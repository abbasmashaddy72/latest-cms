<?php

declare(strict_types=1);

namespace Modules\Base\Providers\Concerns;

use Illuminate\Support\Facades\Gate;

trait RegistersModelPolicies
{
    /** @return array<class-string, class-string> */
    abstract protected function modelPolicies(): array;

    protected function registerModelPolicies(): void
    {
        foreach ($this->modelPolicies() as $model => $policy) {
            Gate::policy($model, $policy);
        }
    }
}
