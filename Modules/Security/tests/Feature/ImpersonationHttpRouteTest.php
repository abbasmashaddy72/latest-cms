<?php

declare(strict_types=1);

namespace Modules\Security\Tests\Feature;

use Modules\Base\Tests\Concerns\TenantTestFixtures;
use Modules\IAM\Filament\Pages\TenantAuthorizationInspector;
use Modules\IAM\Models\CentralUser;
use Modules\IAM\Models\TenantUser;
use Modules\Security\Models\ImpersonationSession;
use Modules\Security\Services\ImpersonationService;
use Modules\Security\Services\StanclImpersonationBroker;
use Spatie\Permission\Models\Permission;
use Tests\Support\TestRecordSeeder;
use Tests\TestCase;

class ImpersonationHttpRouteTest extends TestCase
{
    use TenantTestFixtures;

    public function test_an_authorized_central_operator_can_redeem_a_tenant_domain_link_once(): void
    {
        $tenant = $this->phaseTenant('RouteImpersonate');
        $subjectId = $tenant->run(fn (): string => (string) TenantUser::query()
            ->where('is_active', true)
            ->firstOrFail()
            ->getKey());
        $domain = $tenant->domains()->value('domain');
        tenancy()->end();

        $operator = TestRecordSeeder::create(CentralUser::class, []);
        $operator->givePermissionTo(Permission::findOrCreate('impersonate_tenant', 'web'));
        $this->actingAs($operator, 'web');

        $unverified = $tenant->domains()->create(['domain' => 'pending-support.example.org']);
        self::assertFalse(app(StanclImpersonationBroker::class)->authorized((string) $operator->id, (string) $tenant->id, $subjectId, 'https://' . $unverified->domain . '/insure360'));
        $destination = 'https://' . $domain . '/insure360';
        $token = app(ImpersonationService::class)->issue(
            (string) $tenant->getTenantKey(),
            $subjectId,
            $destination,
            'Investigating a support request'
        );

        $this->get('https://' . $domain . '/impersonate/' . $token)->assertRedirect($destination);

        $this->get('https://' . $domain . '/impersonate/' . $token)->assertForbidden();
    }

    public function test_valid_new_token_is_not_blocked_by_an_old_impersonation_session(): void
    {
        $tenant = $this->phaseTenant('RouteImpersonateLease');
        $subjectId = $tenant->run(fn (): string => (string) TenantUser::query()
            ->where('is_active', true)
            ->firstOrFail()
            ->getKey());
        $domain = $tenant->domains()->value('domain');
        tenancy()->end();

        $operator = TestRecordSeeder::create(CentralUser::class, []);
        $operator->givePermissionTo(Permission::findOrCreate('impersonate_tenant', 'web'));
        $this->actingAs($operator, 'web');
        $destination = 'https://' . $domain . '/insure360';
        $token = app(ImpersonationService::class)->issue(
            (string) $tenant->getTenantKey(),
            $subjectId,
            $destination,
            'Investigating another authorized support request',
        );

        // A previously expired/removed lease must not be evaluated before
        // the new token. The redeem service still checks the new token fully.
        $this->withSession(['security.impersonation' => 'previous-lease'])->get('https://' . $domain . '/impersonate/' . $token)->assertRedirect($destination);

        $this->get('https://' . $domain . '/impersonate/' . $token)->assertForbidden();
    }

    public function test_stop_impersonation_rejects_a_normal_tenant_session(): void
    {
        $tenant = $this->phaseTenant('ImpersonationStopDenied');
        $domain = $tenant->domains()->value('domain');
        tenancy()->end();

        $this->post('https://' . $domain . '/impersonation/stop')->assertForbidden();
    }

    public function test_stop_impersonation_ends_the_lease_and_logs_out_the_tenant_guard(): void
    {
        $tenant = $this->phaseTenant('ImpersonationStopAllowed');
        $subjectId = $tenant->run(fn (): string => (string) TenantUser::query()
            ->where('is_active', true)
            ->firstOrFail()
            ->getKey());
        $domain = $tenant->domains()->value('domain');
        tenancy()->end();

        $operator = TestRecordSeeder::create(CentralUser::class, []);
        $operator->givePermissionTo(Permission::findOrCreate('impersonate_tenant', 'web'));
        $this->actingAs($operator, 'web');
        $token = app(ImpersonationService::class)->issue(
            (string) $tenant->getTenantKey(),
            $subjectId,
            'https://' . $domain . '/insure360',
            'Investigating a legitimate support request',
        );
        $this->get('https://' . $domain . '/impersonate/' . $token)->assertRedirect();

        $this->post('https://' . $domain . '/impersonation/stop')->assertStatus(303);

        $this->assertGuest('tenant');
        self::assertNotNull(ImpersonationSession::query()
            ->where('subject_key', $subjectId)
            ->latest('started_at')
            ->firstOrFail()->ended_at);
    }

    public function test_impersonated_central_inspector_can_open_the_tenant_page(): void
    {
        $tenant = $this->phaseTenant('CentralInspectorLease');
        $subjectId = $tenant->run(fn (): string => (string) TenantUser::query()
            ->where('is_active', true)
            ->firstOrFail()
            ->getKey());
        $domain = $tenant->domains()->value('domain');
        tenancy()->end();

        $operator = TestRecordSeeder::create(CentralUser::class, []);
        $operator->givePermissionTo(Permission::findOrCreate('impersonate_tenant', 'web'));
        $operator->givePermissionTo(Permission::findOrCreate('inspect_authorization', 'web'));
        $operator->givePermissionTo(Permission::findOrCreate('page_AuthorizationInspector', 'web'));
        $this->actingAs($operator, 'web');

        $token = app(ImpersonationService::class)->issue(
            (string) $tenant->getTenantKey(),
            $subjectId,
            'https://' . $domain . '/insure360',
            'Investigating an authorization issue',
        );
        $this->get('https://' . $domain . '/impersonate/' . $token)->assertRedirect();

        $path = parse_url(
            TenantAuthorizationInspector::getUrl(panel: 'insure360'),
            PHP_URL_PATH,
        );
        $this->get('https://' . $domain . $path)->assertOk();
        $operator->revokePermissionTo('page_AuthorizationInspector');
        $redirector = app('redirect');
        $this->get('https://' . $domain . $path)->assertForbidden();
        // An aborted Livewire render leaves its temporary redirector installed
        // in this multi-request test application; a real next request boots anew.
        $this->app->instance('redirect', $redirector);
        $this->post('https://' . $domain . '/impersonation/stop')->assertStatus(303);
        $this->get('https://' . $domain . $path)->assertRedirect();
    }

    public function test_impersonation_without_central_inspector_grant_cannot_open_inspector(): void
    {
        $tenant = $this->phaseTenant('InspectorGrantRequired');
        $subjectId = $tenant->run(fn (): string => (string) TenantUser::query()
            ->where('is_active', true)
            ->firstOrFail()
            ->getKey());
        $domain = $tenant->domains()->value('domain');
        tenancy()->end();

        $operator = TestRecordSeeder::create(CentralUser::class, []);
        $operator->givePermissionTo(Permission::findOrCreate('impersonate_tenant', 'web'));
        $this->actingAs($operator, 'web');
        $token = app(ImpersonationService::class)->issue(
            (string) $tenant->getTenantKey(),
            $subjectId,
            'https://' . $domain . '/insure360',
            'Investigating an authorization issue',
        );
        $this->get('https://' . $domain . '/impersonate/' . $token)->assertRedirect();

        $path = parse_url(
            TenantAuthorizationInspector::getUrl(panel: 'insure360'),
            PHP_URL_PATH,
        );
        $this->get('https://' . $domain . $path)->assertForbidden();
    }
}
