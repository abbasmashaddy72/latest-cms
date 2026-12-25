<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature;

use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Base\Contracts\CentralActorAuthorizer;
use Modules\Base\Contracts\ContextProvider;
use Modules\Base\Settings\SettingsScope;
use Modules\Base\Tests\Concerns\CommercialFixtures;
use Modules\Comms\Settings\EmailSettings;
use Modules\Comms\Tests\Concerns\SeedsEmailSettings;
use Modules\IAM\Models\CentralUser;
use Modules\IAM\Models\TenantUser;
use Modules\Tenant\Cache\TenantCacheBootstrapper;
use Modules\Tenant\Filament\Central\Pages\PlatformSettings;
use Modules\Tenant\Models\Tenant;
use Modules\Tenant\Services\TenantOnboarding;
use Modules\Tenant\Settings\ApplyCentralSettings;
use Modules\Tenant\Settings\LocalizationSettings;
use Modules\Tenant\Settings\SmsSettings;
use Modules\Tenant\Settings\ThemeSettings;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Stancl\Tenancy\Bootstrappers\DatabaseTenancyBootstrapper;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\TestRecordSeeder;
use Tests\TestCase;

class SettingsTemplateTest extends TestCase
{
    use CommercialFixtures {
        setUp as setupCommercial;
    }
    use SeedsEmailSettings;

    private string $directory;

    private CentralUser $admin;

    private array $clients = [];

    protected function setUp(): void
    {
        $this->setupCommercial();
        $this->directory = sys_get_temp_dir() . '/insure360-settings-' . Str::uuid();
        mkdir($this->directory, 0700);
        $this->app->useDatabasePath($this->directory);
        config([
            'tenancy.bootstrappers' => [
                DatabaseTenancyBootstrapper::class,
                TenantCacheBootstrapper::class,
            ],
        ]);
        $this->admin = TestRecordSeeder::create(CentralUser::class, []);

        foreach ([
            'apply_settings_tenants',
            'update_tenant',
            'edit_email_configuration',
        ] as $permission) {
            $this->admin->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }

        foreach ([
            'A',
            'B',
        ] as $key) {
            $tenant = app(TenantOnboarding::class)
                ->create($this->identity($key), strtolower($key) . '.example.test', $this->plan([
                    'enabled_modules' => [
                        'hrm',
                        'comms',
                    ],
                ]));
            touch(database_path($tenant->database()->getName()));
            $tenant->run(function () use ($key): void {
                (require glob(module_path('Base', 'database/migrations/*create_settings_table.php'))[0])->up();
                (require module_path('Security', 'database/migrations/2026_10_04_000002_create_activity_log_table.php'))->up();
                self::assertSame(0, Artisan::call('migrate', [
                    '--path' => [
                        module_path('IAM', 'database/migrations/2024_06_23_162323_create_authorization_tables.php'),
                        module_path('Comms', 'database/migrations'),
                    ],
                    '--realpath' => true,
                    '--force' => true,
                ]));
                app(LocalizationSettings::class)->fill(['date_format' => 'Y-m-d'])->save();
                $this->seedEmailSettings([
                    'is_active' => true,
                    'email_password' => 'secret-' . $key,
                    'email_host' => strtolower($key) . '.mail.example',
                    'from_address' => strtolower($key) . '@example.test',
                ]);
            });
            $tenant->update(['provisioning_status' => 'ready']);
            $this->clients[] = $tenant;
        }
        app(LocalizationSettings::class)->fill(['date_format' => 'd M Y'])->save();
        $this->seedEmailSettings([
            'is_active' => true,
            'sender_name' => 'Shared presentation',
            'email_password' => 'platform-secret',
            'email_host' => 'platform.mail.example',
        ]);
        $this->actingAs($this->admin, 'web');
    }

    protected function tearDown(): void
    {
        if (tenancy()->initialized) {
            tenancy()->end();
        }
        DB::purge('tenant');
        File::deleteDirectory($this->directory);
        parent::tearDown();
    }

    public static function deniedSmsTransfers(): iterable
    {
        yield 'revoked apply grant' => ['apply_settings_tenants'];

        yield 'revoked tenant grant' => ['update_tenant'];

        yield 'revoked sms grant' => ['edit_sms_settings'];

        yield 'inactive operator' => ['inactive'];

        yield 'transport field' => ['transport'];
    }

    public function test_shared_settings_wizard_previews_company_names_before_applying_reviewed_localization_defaults(): void
    {
        $this->admin->givePermissionTo(Permission::findOrCreate('page_PlatformSettings', 'web'));
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        try {
            $page = Livewire::test(PlatformSettings::class)
                ->mountAction('apply_to_tenants_modal')
                ->fillForm([
                    'tenants' => array_column($this->clients, 'id'),
                    'groups' => ['localization'],
                ])
                ->goToNextWizardStep()
                ->assertHasNoFormErrors()->assertMountedActionModalSee('Company A')->assertMountedActionModalSee('Company B');
            self::assertCount(2, $page->get('settingsPreview'));
            self::assertStringNotContainsString('secret', json_encode($page->get('settingsPreview')));
            $page->callMountedAction()->assertHasNoFormErrors();

            foreach ($this->clients as $tenant) {
                self::assertSame('d M Y', $tenant->run(fn (): string => app(LocalizationSettings::class)->date_format));
            }
            self::assertFalse(tenancy()->initialized);
        } finally {
            Filament::setCurrentPanel(null);
        }
    }

    public function test_central_theme_defaults_are_not_copied_into_tenant_settings(): void
    {
        self::assertSame(SettingsScope::Central, ThemeSettings::scope());
        app(ThemeSettings::class)->fill(['theme_key' => 'warm'])->save();

        try {
            app(ApplyCentralSettings::class)->preview($this->admin, array_column($this->clients, 'id'), ['theme']);
            self::fail('Central theme defaults must not be copied into tenant settings.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('groups', $exception->errors());
        }

        foreach ($this->clients as $tenant) {
            $tenant->run(function (): void {
                self::assertSame('warm', app(ThemeSettings::class)->theme_key);
                $this->assertDatabaseMissing('settings', ['group' => 'theme'], 'tenant');
            });
        }

        self::assertFalse(tenancy()->initialized);
        self::assertSame('warm', app(ThemeSettings::class)->theme_key);
    }

    public function test_presentation_transfer_preserves_stale_transport_and_disabled_configuration(): void
    {
        $origin = app(ContextProvider::class)->current();
        $tenant = $this->clients[0];
        $tenant->run(function () use ($origin, $tenant): void {
            $settings = app(EmailSettings::class);
            $this->seedEmailSettings([
                'email_host' => 'new.mail.example',
                'email_password' => 'new-secret',
                'is_active' => false,
            ]);
            $settings->email_host = 'forged.mail.example';
            $settings->applyPresentationDefaults(['sender_name' => 'Reviewed presentation', 'footer' => 'Reviewed footer'], $this->admin, (string) $tenant->id, $origin);
            $updated = app(EmailSettings::class);
            self::assertSame('Reviewed presentation', $updated->sender_name);
            self::assertSame('Reviewed footer', $updated->footer);
            self::assertSame('new.mail.example', $updated->email_host);
            self::assertSame('new-secret', $updated->email_password);
            self::assertFalse($updated->is_active);
        });
    }

    public function test_presentation_transfer_rejects_transport_fields_without_writes(): void
    {
        $origin = app(ContextProvider::class)->current();
        $tenant = $this->clients[0];
        $tenant->run(function () use ($origin, $tenant): void {
            $before = DB::table('settings')
                ->where('group', 'email')
                ->orderBy('key')
                ->get()
                ->toArray();

            try {
                app(EmailSettings::class)->applyPresentationDefaults(['email_host' => 'forged.mail.example'], $this->admin, (string) $tenant->id, $origin);
                self::fail('Transport fields must not cross into a tenant.');
            } catch (HttpException $exception) {
                self::assertSame(422, $exception->getStatusCode());
            }
            self::assertEquals($before, DB::table('settings')
                ->where('group', 'email')
                ->orderBy('key')
                ->get()
                ->toArray());
        });
    }

    public function test_presentation_transfer_denies_revoked_central_permission_without_writes(): void
    {
        $origin = app(ContextProvider::class)->current();
        $tenant = $this->clients[0];
        $this->admin->revokePermissionTo('edit_email_configuration');
        $tenant->run(function () use ($origin, $tenant): void {
            $before = DB::table('settings')
                ->where('group', 'email')
                ->orderBy('key')
                ->get()
                ->toArray();

            try {
                app(EmailSettings::class)->applyPresentationDefaults(['sender_name' => 'Denied presentation'], $this->admin, (string) $tenant->id, $origin);
                self::fail('Revoked transfer must be denied.');
            } catch (HttpException $exception) {
                self::assertSame(403, $exception->getStatusCode());
            }
            self::assertEquals($before, DB::table('settings')
                ->where('group', 'email')
                ->orderBy('key')
                ->get()
                ->toArray());
        });
    }

    public function test_sms_sender_defaults_apply_without_overwriting_tenant_transport(): void
    {
        $this->admin->givePermissionTo(Permission::findOrCreate('edit_sms_settings', 'web'));
        app(SmsSettings::class)->fill(['sender_identity' => 'CENTRAL'])->save();
        $tenant = $this->clients[0];
        $tenant->run(function (): void {
            app(SmsSettings::class)
                ->fill([
                    'enabled' => false,
                    'sender_identity' => 'TENANT',
                    'api_key' => 'tenant-provider-key',
                    'api_endpoint' => 'https://tenant.example.test/sms',
                ])->save();
        });

        $service = app(ApplyCentralSettings::class);
        $preview = $service->preview($this->admin, [(string) $tenant->id], ['sms']);
        self::assertSame('sender_identity', $preview[(string) $tenant->id][0]['key']);
        self::assertStringNotContainsString('tenant-provider-key', json_encode($preview));
        self::assertSame('applied', $service->apply($this->admin, [(string) $tenant->id], ['sms'], $preview)[(string) $tenant->id]['status']);
        $tenant->run(function (): void {
            self::assertSame('CENTRAL', app(SmsSettings::class)->sender_identity);
            self::assertSame('tenant-provider-key', app(SmsSettings::class)->api_key);
            self::assertSame('https://tenant.example.test/sms', app(SmsSettings::class)->api_endpoint);
            self::assertFalse(app(SmsSettings::class)->enabled);
        });
    }

    #[DataProvider('deniedSmsTransfers')]
    public function test_sms_transfer_denies_revoked_actors_and_transport_fields_without_writes(string $reason): void
    {
        $this->admin->givePermissionTo(Permission::findOrCreate('edit_sms_settings', 'web'));
        $origin = app(ContextProvider::class)->current();
        $tenant = $this->clients[0];

        if ($reason === 'inactive') {
            $this->admin->newQuery()
                ->whereKey($this->admin->getKey())
                ->update(['is_active' => false]);
        } elseif ($reason !== 'transport') {
            $this->admin->revokePermissionTo($reason);
        }

        $tenant->run(function () use ($origin, $tenant, $reason): void {
            $before = DB::table('settings')
                ->where('group', 'sms')
                ->orderBy('key')
                ->get()
                ->toArray();

            try {
                app(SmsSettings::class)->applyPresentationDefaults(
                    $reason === 'transport' ? ['api_key' => 'forged-key'] : ['sender_identity' => 'DENIED'],
                    $this->admin,
                    (string) $tenant->id,
                    $origin,
                );
                self::fail('An unauthorized SMS transfer must not write settings.');
            } catch (HttpException $exception) {
                self::assertSame($reason === 'transport' ? 422 : 403, $exception->getStatusCode());
            }
            self::assertEquals($before, DB::table('settings')
                ->where('group', 'sms')
                ->orderBy('key')
                ->get()
                ->toArray());
            self::assertFalse(app(CentralActorAuthorizer::class)->allows(new TenantUser, 'edit_sms_settings'));
        });
    }

    public function test_preview_and_apply_preserve_each_tenants_credentials_and_context(): void
    {
        $ids = array_map(fn (Tenant $tenant): string => $tenant->id, $this->clients);
        $service = app(ApplyCentralSettings::class);
        $preview = $service->preview($this->admin, $ids, [
            'localization',
            'email',
        ]);
        self::assertCount(2, $preview);
        self::assertStringNotContainsString('secret', json_encode($preview));
        $result = $service->apply($this->admin, $ids, [
            'localization',
            'email',
        ], $preview);
        self::assertSame([
            'applied',
            'applied',
        ], array_column($result, 'status'), json_encode($result, JSON_THROW_ON_ERROR));

        foreach ($this->clients as $index => $tenant) {
            $key = $index === 0 ? 'A' : 'B';
            $tenant->run(function () use ($key): void {
                self::assertSame('d M Y', app(LocalizationSettings::class)->date_format);
                $settings = app(EmailSettings::class);
                self::assertSame('Shared presentation', $settings->sender_name);
                self::assertSame('secret-' . $key, $settings->email_password);
                self::assertSame(strtolower($key) . '.mail.example', $settings->email_host);
                self::assertSame(strtolower($key) . '@example.test', $settings->from_address);
            });
        }
        self::assertFalse(tenancy()->initialized);
        self::assertSame('platform-secret', app(EmailSettings::class)->email_password);
    }

    public function test_unready_client_rejects_the_batch_before_any_write(): void
    {
        $this->clients[1]->update(['provisioning_status' => 'failed']);

        try {
            app(ApplyCentralSettings::class)->apply($this->admin, array_column($this->clients, 'id'), ['localization']);
            self::fail('Unready tenant was accepted.');
        } catch (ValidationException) {
            self::assertSame('Y-m-d', $this->clients[0]->run(fn (): string => app(LocalizationSettings::class)->date_format));
        }
        self::assertFalse(tenancy()->initialized);
    }

    public function test_apply_requires_permission_and_each_tenants_policy(): void
    {
        $user = TestRecordSeeder::create(CentralUser::class, []);
        $user->givePermissionTo(Permission::findOrCreate('apply_settings_tenants', 'web'));
        $this->expectException(AuthorizationException::class);
        app(ApplyCentralSettings::class)->apply($user, [$this->clients[0]->id], ['localization']);
    }

    public function test_reviewed_defaults_reject_changes_since_preview_without_overwriting_clients(): void
    {
        $service = app(ApplyCentralSettings::class);
        $ids = array_column($this->clients, 'id');
        $reviewed = $service->preview($this->admin, $ids, ['localization']);
        app(LocalizationSettings::class)->fill(['date_format' => 'd/m/Y'])->save();

        try {
            $service->apply($this->admin, $ids, ['localization'], $reviewed);
            self::fail('A stale preview was applied.');
        } catch (ValidationException) {
            foreach ($this->clients as $tenant) {
                self::assertSame('Y-m-d', $tenant->run(fn (): string => app(LocalizationSettings::class)->date_format));
            }
        }
        self::assertFalse(tenancy()->initialized);
    }
}
