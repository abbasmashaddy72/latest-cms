<?php

declare(strict_types=1);

namespace Modules\Security\Tests\Feature;

use Filament\Facades\Filament;
use Modules\Base\Tests\Concerns\TenantTestFixtures;
use Modules\IAM\Filament\Pages\TenantAuthorizationInspector;
use Modules\IAM\Models\TenantUser;
use Modules\Security\Filament\Central\Pages\SecurityOperations;
use Tests\TestCase;

class SecurityPanelIsolationTest extends TestCase
{
    use TenantTestFixtures;

    public function test_security_operations_is_registered_on_central_only(): void
    {
        self::assertContains(SecurityOperations::class, Filament::getPanel('central')->getPages());
        self::assertNotContains(TenantAuthorizationInspector::class, Filament::getPanel('central')->getPages());

        foreach (['insure360', 'cms'] as $panel) {
            self::assertNotContains(SecurityOperations::class, Filament::getPanel($panel)->getPages());
        }
    }

    public function test_normal_tenant_cannot_access_the_inspector(): void
    {
        $tenant = $this->phaseTenant('InspectorRequiresImpersonation');
        tenancy()->initialize($tenant);
        $user = TenantUser::query()->where('is_active', true)->firstOrFail();
        $this->actingAs($user, 'tenant');
        Filament::setCurrentPanel(Filament::getPanel('insure360'));

        self::assertFalse(TenantAuthorizationInspector::canAccess());
        self::assertFalse(SecurityOperations::canAccess());

        $path = parse_url(TenantAuthorizationInspector::getUrl(panel: 'insure360'), PHP_URL_PATH);
        $domain = $tenant->domains()->value('domain');
        $this->get('https://' . $domain . $path)->assertForbidden();
    }
}
