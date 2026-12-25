<?php

declare(strict_types=1);

namespace Modules\IAM\Tests\Feature;

use Modules\IAM\Authorization\ShieldPermissionCatalogue;
use Tests\TestCase;

class PageActionPermissionOwnershipTest extends TestCase
{
    public function test_payment_page_owns_its_existing_action_grants_without_renaming(): void
    {
        $manifest = json_decode(file_get_contents(module_path('Payment', 'module.json')), true, 512, JSON_THROW_ON_ERROR);
        $page = collect($manifest['surfaces']['pages'])->firstWhere('key', 'payment_payment_administration_page');
        $actions = collect($page['permissions']['actions'])
            ->map(fn (array $action): string => $action['prefix'] . '_' . $action['identifier'])
            ->all();

        self::assertSame(['view_payment', 'configure_payment', 'reconcile_payment'], $actions);
        self::assertSame([], $manifest['custom_permissions']);
        self::assertContains('page_PaymentAdministration', app(ShieldPermissionCatalogue::class)->forModule('payment'));
        self::assertContains('configure_payment', app(ShieldPermissionCatalogue::class)->forModule('payment'));
        self::assertArrayHasKey('configure_payment', app(ShieldPermissionCatalogue::class)->customForPanel('central'));
        self::assertArrayNotHasKey('configure_payment', app(ShieldPermissionCatalogue::class)->customForPanel('insure360'));
    }

    public function test_website_settings_page_owns_the_same_cms_only_grant(): void
    {
        $manifest = json_decode(file_get_contents(module_path('CMS', 'module.json')), true, 512, JSON_THROW_ON_ERROR);
        $page = collect($manifest['surfaces']['pages'])->firstWhere('key', 'cms.website_settings_page');
        self::assertSame('manage_website_settings', $page['permissions']['actions'][0]['prefix'] . '_' . $page['permissions']['actions'][0]['identifier']);
        self::assertSame([], $manifest['custom_permissions']);
        self::assertArrayHasKey('manage_website_settings', app(ShieldPermissionCatalogue::class)->customForPanel('cms'));
        self::assertArrayNotHasKey('manage_website_settings', app(ShieldPermissionCatalogue::class)->customForPanel('central'));
    }
}
