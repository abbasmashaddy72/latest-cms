<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature;

use Modules\Base\Contracts\ActorAuthorizer;
use Modules\Base\Contracts\ContextProvider;
use Modules\Base\Contracts\ModuleAccess;
use Modules\Base\Contracts\ModulePermissionCatalogue;
use Modules\Base\DTOs\AccessDecision;
use Modules\Base\DTOs\ActorContext;
use Modules\Base\DTOs\ExecutionContext;
use Modules\CMS\Settings\WebsiteSettings;
use Modules\Comms\Settings\EmailSettings;
use Modules\Filament\Settings\SettingsRegistry;
use Modules\Filament\Settings\SettingsSection;
use Modules\Tenant\Settings\ThemeSettings;
use Tests\TestCase;

class SettingsSectionAuthorizationTest extends TestCase
{
    public function test_every_internal_platform_section_has_separate_view_and_edit_manifest_abilities(): void
    {
        $tenantManifest = json_decode((string) file_get_contents(module_path('Tenant', 'module.json')), true, 512, JSON_THROW_ON_ERROR);
        $commsManifest = json_decode((string) file_get_contents(module_path('Comms', 'module.json')), true, 512, JSON_THROW_ON_ERROR);
        $tenantAbilities = array_column($tenantManifest['custom_permissions'], 'name');
        $commsAbilities = array_column($commsManifest['custom_permissions'], 'name');
        $sections = app(SettingsRegistry::class)->all();

        foreach (['general', 'branding', 'theme', 'sms', 'localization'] as $key) {
            $view = 'view_' . $key . '_settings';
            $edit = 'edit_' . $key . '_settings';
            self::assertContains($view, $tenantAbilities);
            self::assertContains($edit, $tenantAbilities);
            self::assertContains($view, $sections[$key]->viewPermissions);
            self::assertContains($edit, $sections[$key]->viewPermissions);

            self::assertSame([$edit], $sections[$key]->editPermissions);
        }

        self::assertContains('manage_website_settings', app(ModulePermissionCatalogue::class)->forModule('cms'));
        self::assertArrayNotHasKey('contact', $sections);
        self::assertSame(WebsiteSettings::class, $sections['website']->settingsClass);
        self::assertSame('cms', $sections['website']->module);
        self::assertArrayHasKey('contact_email', WebsiteSettings::properties());
        self::assertArrayHasKey('contact_phone', WebsiteSettings::properties());
        self::assertSame(['manage_website_settings'], $sections['website']->editPermissions);
        self::assertFalse(($sections['website']->visible)(), 'Website/contact settings must be scoped to the CMS panel.');
        self::assertContains('view_email_configuration', $commsAbilities);
        self::assertContains('edit_email_configuration', $commsAbilities);
        self::assertContains('test_email_configuration', $commsAbilities);
        self::assertNotContains('manage_email_configuration', $commsAbilities);
        self::assertNotContains('edit_tenant_theme', $tenantAbilities);
        self::assertSame(['edit_email_configuration'], $sections['email']->editPermissions);
        self::assertContains('view_email_configuration', $sections['email']->viewPermissions);
        self::assertContains('edit_email_configuration', $sections['email']->viewPermissions);
    }

    public function test_view_and_edit_permissions_are_enforced_separately_and_revocation_is_immediate(): void
    {
        $this->app->instance(ContextProvider::class, new class implements ContextProvider
        {
            public function current(): ExecutionContext
            {
                return new ExecutionContext('one', new ActorContext('1', 'tenant'));
            }
        });
        $authorizer = new class implements ActorAuthorizer
        {
            public array $permissions = [];

            public function allows(string $ability, ExecutionContext $context): bool
            {
                return in_array($ability, $this->permissions, true);
            }
        };
        $access = new class implements ModuleAccess
        {
            public bool $enabled = true;

            public function decide(string $module, ExecutionContext $context): AccessDecision
            {
                return new AccessDecision($module, $this->enabled ? 'allowed' : 'unavailable', 'fixture');
            }
        };
        $this->app->instance(ActorAuthorizer::class, $authorizer);
        $this->app->instance(ModuleAccess::class, $access);

        $registry = new SettingsRegistry;
        $theme = new SettingsSection(
            'theme',
            'Theme',
            ThemeSettings::class,
            module: 'tenant',
            viewPermissions: ['view_theme_settings', 'edit_theme_settings'],
            editPermissions: ['edit_theme_settings']
        );
        $email = new SettingsSection(
            'email',
            'Email',
            EmailSettings::class,
            module: 'comms',
            viewPermissions: ['view_email_configuration', 'edit_email_configuration', 'test_email_configuration'],
            editPermissions: ['edit_email_configuration']
        );
        $contact = new SettingsSection(
            'contact',
            'Contact',
            ThemeSettings::class,
            module: 'tenant',
            viewPermissions: ['view_contact_settings', 'edit_contact_settings', 'manage_website_settings'],
            editAnyPermissions: ['edit_contact_settings', 'manage_website_settings']
        );
        $registry->register($theme);
        $registry->register($email);
        $registry->register($contact);

        $authorizer->permissions = ['page_PlatformSettings', 'manage_tenant_settings'];
        self::assertSame([], $registry->sections());

        $authorizer->permissions = ['view_theme_settings', 'view_email_configuration', 'view_contact_settings'];
        self::assertCount(3, $registry->sections());
        self::assertFalse($registry->canEdit($theme));
        self::assertFalse($registry->canEdit($email));
        self::assertFalse($registry->canEdit($contact));

        $authorizer->permissions = ['edit_theme_settings', 'edit_email_configuration', 'edit_contact_settings'];
        self::assertCount(3, $registry->sections());
        self::assertTrue($registry->canEdit($theme));
        self::assertTrue($registry->canEdit($email));
        self::assertTrue($registry->canEdit($contact));

        $authorizer->permissions = ['test_email_configuration'];
        self::assertSame(['email'], array_keys($registry->sections()));
        self::assertFalse($registry->canEdit($email));

        $authorizer->permissions = ['manage_website_settings'];
        self::assertSame(['contact'], array_keys($registry->sections()));
        self::assertTrue($registry->canEdit($contact));

        $authorizer->permissions = [];
        self::assertSame([], $registry->sections());
        self::assertFalse($registry->canEdit($email));
        $authorizer->permissions = ['edit_email_configuration'];
        $access->enabled = false;
        self::assertSame([], $registry->sections());
        self::assertFalse($registry->canEdit($email));
    }
}
