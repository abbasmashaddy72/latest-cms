<?php

declare(strict_types=1);

namespace Modules\IAM\Tests\Feature;

use Filament\Facades\Filament;
use Illuminate\Support\Facades\Gate;
use Modules\Base\Tests\Concerns\TenantTestFixtures;
use Modules\IAM\Authorization\InspectorOptions;
use Modules\IAM\Models\TenantUser;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class InspectorOptionsTest extends TestCase
{
    use TenantTestFixtures;

    public function test_record_selectors_use_registered_model_titles_and_permission_checks(): void
    {
        $tenant = $this->phaseTenant('InspectorRecordSelector');
        tenancy()->initialize($tenant);
        $operator = TenantUser::query()->where('is_active', true)->firstOrFail();
        $operator->givePermissionTo(Permission::findOrCreate('inspect_authorization', 'tenant'));
        $this->actingAs($operator, 'tenant');
        Filament::setCurrentPanel(Filament::getPanel('insure360'));
        Gate::before(fn ($actor, string $ability, array $arguments = []): ?bool => $ability === 'view' && ($arguments[0] ?? null) instanceof TenantUser ? true : null);

        $options = app(InspectorOptions::class);
        self::assertArrayHasKey(TenantUser::class, $options->resources());
        $records = $options->records(TenantUser::class, $operator->name);
        self::assertArrayHasKey((string) $operator->getKey(), $records);
        self::assertStringContainsString('#' . $operator->getKey(), $records[(string) $operator->getKey()]);
        self::assertSame($records[(string) $operator->getKey()], $options->recordLabelFor(TenantUser::class, $operator->getKey()));
        self::assertArrayHasKey((string) $operator->getKey(), $options->actors($operator->name));
    }
}
