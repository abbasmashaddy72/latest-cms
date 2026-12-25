<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Feature;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use LogicException;
use Modules\Base\Modules\DocumentationDefinition;
use Modules\Base\Modules\ModuleDefinition;
use Modules\Base\Modules\ModuleRegistry;
use Modules\Developer\Developer\DocumentationPublisher;
use Modules\IAM\Models\CentralUser;
use Modules\IAM\Models\TenantUser;
use Modules\Tenant\Models\Tenant;
use Spatie\Permission\Models\Permission;
use Tests\Support\TestRecordSeeder;
use Tests\TestCase;

class FoundationDocumentationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['activitylog.enabled' => false]);
        self::assertSame(0, Artisan::call('migrate', ['--force' => true]));
    }

    public function test_canonical_sources_generate_deterministically_and_render_in_installed_larecipe(): void
    {
        // Never regenerate tracked resources/docs during a test run.
        // Verify publishing against an isolated, report-owned output directory.
        $output = storage_path('test-reports/modules/Base/documentation/' . bin2hex(random_bytes(8)));
        $publisher = app(DocumentationPublisher::class);
        $build = $publisher->publish($output);
        self::assertGreaterThan(0, $build['pages']);
        self::assertSame(0, $publisher->publish($output, true)['changed']);
        $actor = $this->operator([
            'view_documentation',
            'view_documentation_operations',
        ]);
        $this->actingAs($actor, 'web');
        $response = $this->get('/docs/1.0/base-developer-kt');
        $response->assertOk()->assertSee('Base public contracts and developer KT')->assertSee('AuditEmitter');
        $this->get('/docs/1.0/base-overview')->assertOk();
        $this->get('/docs/1.0/_search')->assertOk();
        $map = json_decode(file_get_contents($output . '/source-map.json'), true);
        $expectedPages = [];

        foreach (app(ModuleRegistry::class)->all() as $module) {
            foreach ($module->documentation as $page) {
                $expectedPages['1.0/' . $page->key] = $page->source;
            }
        }

        foreach (config('foundation.documentation.pages') as $page) {
            $expectedPages['1.0/' . $page['key']] = $page['source'];
        }
        $actualPages = array_map(fn (array $page): string => $page['source'], $map['pages']);
        ksort($expectedPages);
        ksort($actualPages);
        self::assertSame($expectedPages, $actualPages);
        self::assertSame('resources/docs/kt/modules/tenant/configuration.md', $map['pages']['1.0/tenant-configuration']['source']);
        $this->get('/docs/1.0/tenant-widgets')->assertOk()->assertSee('TenantOverview');
        $this->get('/docs/1.0/comms-email-configuration')
            ->assertOk()
            ->assertSee('ConfiguredEmailTransport')
            ->assertSee('EmailSettings');
        self::assertSame('resources/docs/kt/modules/base/developer-kt.md', $map['pages']['1.0/base-developer-kt']['source']);
        self::assertFalse(is_file(public_path('docs/source-map.json')));
    }

    public function test_anonymous_wrong_guard_and_unpermitted_central_users_are_denied(): void
    {
        $this->get('/docs/1.0/base-overview')->assertStatus(401);
        $tenantUser = (new TenantUser)
            ->forceFill([
                'id' => 42,
                'name' => 'Tenant Actor',
                'email' => 'tenant-fixture@example.test',
            ]);
        $this->actingAs($tenantUser, 'tenant');
        $this->get('/docs/1.0/base-overview')->assertStatus(401);
        $this->actingAs($this->operator([]), 'web');
        $this->get('/docs/1.0/base-overview')->assertForbidden();
        $this->get('/docs/1.0/_search')->assertForbidden();
    }

    public function test_production_operations_audience_has_filtered_navigation_and_no_internal_search(): void
    {
        $this->actingAs($this->operator([
            'view_documentation',
            'view_documentation_operations',
        ]), 'web');
        $this->app['env'] = 'production';
        $route = app('router')->getRoutes()->match(Request::create('/docs'));
        mkdir(storage_path('test-reports'), 0775, true);
        fwrite(STDERR, json_encode([
            'route' => $route->getName(),
            'uri' => $route->uri(),
            'middleware' => $route->gatherMiddleware(),
        ], JSON_PRETTY_PRINT) . PHP_EOL);
        $this->get('/docs')->assertRedirect('/docs/1.0/operations');
        $this->get('/docs/1.0/operations')->assertOk()->assertDontSee('Base public contracts and developer KT');
        $this->get('/docs/1.0/base-overview')->assertForbidden();
        $this->get('/docs/1.0/_search')->assertForbidden();
    }

    public function test_tenant_context_unknown_version_and_path_are_rejected_and_guard_restores_after_render(): void
    {
        $this->actingAs($this->operator(['view_documentation']), 'web');
        Auth::shouldUse('tenant');
        $this->get('/docs/1.0/base-overview')->assertOk();
        self::assertSame('tenant', Auth::getDefaultDriver());
        $this->get('/docs/99.0/base-overview')->assertNotFound();
        $this->get('/docs/1.0/unknown-page')->assertForbidden();
        $state = tenancy();
        $state->initialized = true;
        $state->tenant = new Tenant(['id' => 'foreign-context']);

        try {
            $this->get('/docs/1.0/base-overview')->assertForbidden();
        } finally {
            $state->initialized = false;
            $state->tenant = null;
        }
    }

    public function test_placeholders_fail_completeness_and_builder_deletes_only_its_stale_output(): void
    {
        $directory = storage_path('framework/testing/foundation-docs-' . bin2hex(random_bytes(6)));
        $files = new Filesystem;
        $files->ensureDirectoryExists($directory . '/sources');
        $files->put($directory . '/sources/one.md', "# Fixture\n\n" . str_repeat('Actual implemented fixture behavior and deterministic scoped test evidence. ', 8));
        $files->put($directory . '/sources/two.md', "# Other fixture\n\n" . str_repeat('Owned source, permission and failure behavior are documented here. ', 8));

        try {
            $registry = new ModuleRegistry;
            $registry->register(new ModuleDefinition('fixture', 'Fixture', documentation: [
                new DocumentationDefinition('one', 'sources/one.md', 'One'),
                new DocumentationDefinition('two', 'sources/two.md', 'Two'),
            ]));
            $publisher = new DocumentationPublisher($registry, $files, $directory);
            self::assertSame(2, $publisher->publish($directory . '/output')['pages']);
            $files->put($directory . '/output/legacy.md', 'Retained unowned historical page.');
            $registry = new ModuleRegistry;
            $registry->register(new ModuleDefinition('fixture', 'Fixture', documentation: [new DocumentationDefinition('one', 'sources/one.md', 'One')]));
            $publisher = new DocumentationPublisher($registry, $files, $directory);
            self::assertSame(['1.0/two.md'], $publisher->publish($directory . '/output')['stale']);
            self::assertFalse($files->exists($directory . '/output/1.0/two.md'));
            self::assertTrue($files->exists($directory . '/output/legacy.md'));
            $files->put($directory . '/sources/one.md', "# Fixture\n\nREPLACE_ME\n" . str_repeat('Draft context. ', 50));
            $this->expectException(LogicException::class);
            $publisher->publish($directory . '/output');
        } finally {
            $files->deleteDirectory($directory);
        }
    }

    public function test_stale_source_links_fail_before_publishing_partial_output(): void
    {
        $directory = storage_path('framework/testing/foundation-links-' . bin2hex(random_bytes(6)));
        $files = new Filesystem;
        $files->ensureDirectoryExists($directory . '/sources');
        $files->put($directory . '/sources/one.md', "# Fixture\n\n[Missing](/docs/1.0/missing)\n" . str_repeat('Actual owned fixture behavior. ', 30));

        try {
            $registry = new ModuleRegistry;
            $registry->register(new ModuleDefinition('fixture', 'Fixture', documentation: [new DocumentationDefinition('one', 'sources/one.md', 'One')]));
            $publisher = new DocumentationPublisher($registry, $files, $directory);

            try {
                $publisher->publish($directory . '/output');
                self::fail('Expected a stale link rejection.');
            } catch (LogicException) {
                self::assertFalse($files->exists($directory . '/output'));
            }
        } finally {
            $files->deleteDirectory($directory);
        }
    }

    private function operator(array $abilities): CentralUser
    {
        $actor = TestRecordSeeder::create(CentralUser::class, [
            'name' => 'Documentation Fixture',
            'email' => 'docs-fixture@example.test',
        ]);

        foreach ($abilities as $ability) {
            Permission::findOrCreate($ability, 'web');
        }

        if ($abilities !== []) {
            $actor->givePermissionTo($abilities);
        }

        return $actor;
    }
}
