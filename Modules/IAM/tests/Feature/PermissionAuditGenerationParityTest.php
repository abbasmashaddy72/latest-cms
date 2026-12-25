<?php

declare(strict_types=1);

namespace Modules\IAM\Tests\Feature;

use Modules\Acct\Filament\Resources\TransactionResource;
use Modules\Comms\Filament\Resources\CampaignResource;
use Modules\Comms\Filament\Resources\EventResource;
use Modules\Comms\Filament\Resources\MailResource;
use Modules\Comms\Filament\Resources\SuppressionResource;
use Modules\HRM\Filament\Resources\LeaveTypeResource;
use Modules\HRM\Filament\Resources\OrganizationPositionResource;
use Modules\IAM\Authorization\ShieldPermissionCatalogue;
use Modules\Tenant\Models\Tenant;
use Stancl\Tenancy\Contracts\Tenant as TenantContract;
use Tests\TestCase;

class PermissionAuditGenerationParityTest extends TestCase
{
    public function test_compatibility_prefixes_follow_tenant_resource_context_and_explicit_overrides(): void
    {
        $this->app->instance(TenantContract::class, new Tenant);

        try {
            $prefixes = app(ShieldPermissionCatalogue::class)->runtimeResourcePrefixes(TransactionResource::class);
            self::assertContains('policy', $prefixes);
            self::assertNotContains('related', $prefixes);

            config(['filament-shield.resources.manage.' . TransactionResource::class => ['view']]);
            self::assertSame(['view'], app(ShieldPermissionCatalogue::class)->runtimeResourcePrefixes(TransactionResource::class));
        } finally {
            $this->app->forgetInstance(TenantContract::class);
        }
    }

    public function test_registered_resource_names_follow_manifest_prefixes_and_underscored_rules(): void
    {
        $catalogue = app(ShieldPermissionCatalogue::class);
        $defaults = (array) config('insure360-shield.resource_defaults', []);
        self::assertNotEmpty($defaults);

        $cases = [
            [MailResource::class, 'mail', 'view_any_mail', 'create_mail'],
            [EventResource::class, 'event', 'view_any_event', 'create_event'],
            [SuppressionResource::class, 'suppression', 'view_any_suppression', 'create_suppression'],
            [LeaveTypeResource::class, 'leave::type', 'view_leave_type', 'view_leave::type'],
            [
                OrganizationPositionResource::class,
                'organization::position',
                'assign_organization_position',
                'assign_organization::position',
            ],
        ];

        foreach ($cases as [$class, $identifier, $expected, $incorrect]) {
            $runtimePrefixes = method_exists($class, 'getPermissionPrefixes') ? $class::getPermissionPrefixes() : $defaults;
            $resolved = $catalogue->registeredResourcePermissions($class, $identifier, $runtimePrefixes);
            self::assertContains($expected, $resolved['names'], $class);
            self::assertNotContains($incorrect, $resolved['names'], $class);
        }
    }

    public function test_portal_resources_use_the_same_persisted_keys_for_both_external_guards(): void
    {
        $catalogue = app(ShieldPermissionCatalogue::class);
        $prefixes = (array) config('insure360-shield.resource_defaults', []);

        foreach (['Motor', 'Health', 'Life', 'SME'] as $line) {
            foreach (['Policy', 'Claim'] as $type) {
                $resource = 'Modules\\Portal\\Filament\\Resources\\' . ($line === 'SME' ? 'Sme' : $line) . $type . 'Resource';
                $identifier = 'portal::' . ($line === 'SME' ? 's::m::e' : strtolower($line)) . '::' . strtolower($type);
                $definition = $catalogue->resourceDefinition($resource);

                self::assertNotNull($definition, $resource);
                self::assertSame($identifier, $definition['identifier']);
                self::assertEqualsCanonicalizing(['customer', 'sub-agent'], $definition['panels']);

                $resolution = $catalogue->registeredResourcePermissions($resource, $identifier, $prefixes);
                self::assertFalse($resolution['fallback'], $resource);
                self::assertCount(count($prefixes), $resolution['names'], $resource);
                self::assertContains('view_any_' . $identifier, $resolution['names']);
                self::assertContains('create_' . $identifier, $resolution['names']);
                self::assertContains('view_any_' . $identifier, $catalogue->forModule('portal'));
            }
        }
    }

    public function test_custom_permissions_remain_owned_by_their_panels(): void
    {
        $catalogue = app(ShieldPermissionCatalogue::class);
        self::assertArrayHasKey('view_dlt_template', $catalogue->customForPanel('central'));
        self::assertArrayHasKey('trigger_event_campaign', $catalogue->customForPanel('central'));
        self::assertArrayHasKey('edit_email_configuration', $catalogue->customForPanel('central'));
        self::assertArrayHasKey('edit_email_configuration', $catalogue->customForPanel('insure360'));
        self::assertArrayHasKey('test_email_configuration', $catalogue->customForPanel('central'));
        self::assertArrayHasKey('test_email_configuration', $catalogue->customForPanel('insure360'));
        self::assertArrayNotHasKey('edit_email_configuration', $catalogue->customForPanel('customer'));
    }

    public function test_context_specific_transaction_abilities_and_inherited_defaults(): void
    {
        $catalogue = app(ShieldPermissionCatalogue::class);
        $transaction = TransactionResource::class;
        $original = $catalogue->resourceDefinition($transaction);
        self::assertIsArray($original);

        $central = $catalogue->registeredResourcePermissions(
            $transaction,
            'transaction',
            array_values(array_diff($original['prefixes'], ['policy'])),
        );
        self::assertContains('related_transaction', $central['names']);
        self::assertNotContains('policy_transaction', $central['names']);

        $tenant = $catalogue->registeredResourcePermissions(
            $transaction,
            'transaction',
            array_values(array_diff($original['prefixes'], ['related'])),
        );
        self::assertContains('policy_transaction', $tenant['names']);
        self::assertNotContains('related_transaction', $tenant['names']);

        $campaign = CampaignResource::class;
        self::assertContains('view_any_campaign', $catalogue->registeredResourcePermissions($campaign, 'campaign', $campaign::getPermissionPrefixes())['names']);
    }
}
