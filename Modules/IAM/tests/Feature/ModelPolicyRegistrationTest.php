<?php

declare(strict_types=1);

namespace Modules\IAM\Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Modules\Base\Models\Country;
use Modules\Filament\Policies\CountryPolicy;
use Modules\Tenant\Models\Tenant;
use Modules\Tenant\Policies\TenantPolicy;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionUnionType;
use Tests\TestCase;

class ModelPolicyRegistrationTest extends TestCase
{
    public function test_registered_policies_accept_the_models_their_providers_register(): void
    {
        foreach (Gate::policies() as $model => $policy) {
            foreach ((new ReflectionClass($policy))
                ->getMethods() as $method) {
                foreach (array_slice($method->getParameters(), 1) as $parameter) {
                    $type = $parameter->getType();
                    $types = $type instanceof ReflectionUnionType ? $type->getTypes() : [$type];
                    $models = array_filter($types, fn ($candidate): bool => $candidate instanceof ReflectionNamedType && ! $candidate->isBuiltin() && is_a($candidate->getName(), Model::class, true));

                    if (! $models) {
                        continue;
                    }
                    $compatible = collect($models)->contains(fn ($candidate): bool => is_a($model, $candidate->getName(), true));
                    self::assertTrue($compatible, $model . ' cannot be passed to ' . $policy . '::' . $method->getName());
                }
            }
        }
    }

    public function test_geo_and_tenant_models_have_explicit_owner_policy_mappings(): void
    {
        self::assertInstanceOf(CountryPolicy::class, Gate::getPolicyFor(Country::class));
        self::assertInstanceOf(TenantPolicy::class, Gate::getPolicyFor(Tenant::class));
        self::assertFalse(is_file(app_path('Providers/PolicyServiceProvider.php')));
    }
}
