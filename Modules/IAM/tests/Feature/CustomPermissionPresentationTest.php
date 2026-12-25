<?php

declare(strict_types=1);

namespace Modules\IAM\Tests\Feature;

use Filament\Facades\Filament;
use Illuminate\Validation\ValidationException;
use Modules\Comms\Filament\Resources\CampaignResource;
use Modules\IAM\Authorization\ShieldPermissionCatalogue;
use Modules\IAM\Filament\Resources\RoleResource;
use Tests\TestCase;

class CustomPermissionPresentationTest extends TestCase
{
    public function test_central_custom_permissions_are_grouped_without_changing_permission_names(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('central'));

        $groups = RoleResource::getCustomPermissionGroups();
        $options = RoleResource::getCustomPermissionOptions();
        $names = [];

        foreach ($groups as $topics) {
            foreach ($topics as $permissions) {
                $names = [...$names, ...array_keys($permissions)];
            }
        }

        $declared = [];

        foreach (glob(base_path('Modules/*/module.json')) as $path) {
            $manifest = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

            foreach ($manifest['custom_permissions'] as $permission) {
                if (in_array('central', $permission['panels'], true)) {
                    $declared[] = $permission['name'];
                }
            }

            foreach ($manifest['surfaces']['pages'] as $page) {
                if (! in_array('central', $page['panels'] ?? [], true)) {
                    continue;
                }

                foreach ($page['permissions']['actions'] ?? [] as $action) {
                    $declared[] = $action['prefix'] . '_' . $action['identifier'];
                }
            }
        }

        self::assertEqualsCanonicalizing(array_values(array_unique($declared)), array_keys($options));
        self::assertEqualsCanonicalizing(array_keys($options), $names);
        self::assertSame('Replay Communication Delivery', $groups['comms']['Delivery Operations']['replay_comms_delivery']);
        self::assertSame('Edit Email Configuration', $groups['comms']['Email Configuration']['edit_email_configuration']);
        self::assertArrayNotHasKey('create_comms::log', $options);
        self::assertArrayNotHasKey('create_comms::message', $options);
        self::assertSame('List Ticket Replies', $groups['support']['Ticket Replies']['view_any_ticket::reply']);
        self::assertArrayHasKey('manage_global_dashboard_layout', $groups['filament']['Dashboards']);
        self::assertArrayNotHasKey('cms', $groups);
    }

    public function test_standard_permission_labels_are_readable_and_resource_sections_have_no_empty_model_path_heading(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('central'));
        config(['filament-shield.shield_resource.show_model_path' => false]);
        $options = RoleResource::getResourcePermissionOptions([
            'resource' => 'campaign',
            'fqcn' => CampaignResource::class,
            'model' => 'Campaign',
        ]);
        self::assertSame('View Any', $options['view_any_campaign']);
        self::assertSame('Delete', $options['delete_campaign']);
        self::assertArrayNotHasKey('delete_any_campaign', $options);

        foreach (RoleResource::getResourceEntitiesSchema() as $section) {
            self::assertStringNotContainsString('::', (string) $section->getHeading());
            self::assertNull($section->getDescription());
        }

        foreach (RoleResource::getPageOptions() as $label) {
            self::assertStringNotContainsString('page_', $label);
        }

        foreach (RoleResource::getWidgetOptions() as $label) {
            self::assertStringNotContainsString('widget_', $label);
        }
    }

    public function test_custom_permission_metadata_retains_panel_and_module_ownership(): void
    {
        $catalogue = app(ShieldPermissionCatalogue::class);
        $central = $catalogue->customDefinitionsForPanel('central');
        $cms = $catalogue->customDefinitionsForPanel('cms');

        self::assertSame('comms', $central['replay_comms_delivery']['module']);
        self::assertArrayNotHasKey('create_comms::log', $central);
        self::assertArrayNotHasKey('manage_website_settings', $central);
        self::assertSame('cms', $cms['manage_website_settings']['module']);
        $tenant = $catalogue->customDefinitionsForPanel('insure360');
        self::assertSame('Assign Organization Position', $tenant['assign']['label']);
        self::assertSame('Organization', $tenant['assign']['group']);
        self::assertSame('Mark Payroll as Paid', $tenant['markPaid']['label']);
        self::assertArrayNotHasKey('assign_super_admin', $cms);
    }

    public function test_cms_only_permissions_cannot_be_submitted_from_central(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('central'));

        $this->expectException(ValidationException::class);

        RoleResource::selectedPermissionNames(['custom_cms_other_actions' => ['manage_website_settings']]);
    }
}
