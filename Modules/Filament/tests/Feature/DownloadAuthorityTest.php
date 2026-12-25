<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature;

use Filament\Actions\Exports\Models\Export;
use Filament\Actions\Imports\Models\Import;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Base\Modules\ManifestLoader;
use Modules\Base\Modules\ModuleRegistry;
use Modules\Base\Tests\Concerns\CommercialFixtures;
use Modules\Filament\Http\Controllers\DownloadExport;
use Modules\Filament\Http\Controllers\DownloadImportFailureCsv;
use Modules\IAM\Models\TenantUser;
use Modules\InCore\Filament\Imports\CustomerImporter;
use Modules\InMotor\Filament\Exports\MotorPolicyExporter;
use Modules\Tenant\Models\Tenant;
use Modules\Tenant\Services\SubscriptionManager;
use Modules\Tenant\Services\TenantMigrationCatalog;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\TestRecordSeeder;
use Tests\TestCase;

class DownloadAuthorityTest extends TestCase
{
    use CommercialFixtures { setUp as setUpCommercial; }

    private Tenant $context;

    private TenantUser $actor;

    protected function setUp(): void
    {
        $this->setUpCommercial();
        config(['tenancy.bootstrappers' => []]);
        $this->context = Tenant::create($this->identity('download-authority'));
        app(SubscriptionManager::class)->subscribe($this->context, $this->plan(['enabled_modules' => ['motor']]));
        $this->context->branches()->firstOrFail();
        config(['database.connections.tenant' => config('database.connections.sqlite')]);
        DB::purge('tenant');
        config(['database.default' => 'tenant']);
        self::assertSame(0, Artisan::call('migrate', [
            '--database' => 'tenant',
            '--path' => app(TenantMigrationCatalog::class)->files(),
            '--realpath' => true,
            '--force' => true,
            '--no-interaction' => true,
        ]));
        tenancy()->initialize($this->context);
        config(['database.default' => 'tenant']);
        $this->actor = TestRecordSeeder::create(TenantUser::class, ['is_active' => true, 'branch_id' => 1]);
        $this->actingAs($this->actor, 'tenant');

        foreach (['import_customer', 'export_motor::policy'] as $permission) {
            $this->actor->givePermissionTo(Permission::findOrCreate($permission, 'tenant'));
        }
        Storage::fake('local');
    }

    public static function denials(): array
    {
        $cases = [];

        foreach (['import', 'export'] as $kind) {
            foreach (['grant', 'inactive', 'module', 'owner'] as $change) {
                $cases[$kind . '-' . $change] = [$kind, $change];
            }
        }

        return $cases;
    }

    public function test_current_owner_can_download_with_private_response_headers(): void
    {
        foreach (['import', 'export'] as $kind) {
            $response = $this->download($kind, $this->record($kind));
            self::assertSame(200, $response->getStatusCode());
            self::assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        }
    }

    #[DataProvider('denials')]
    public function test_saved_download_rechecks_current_authority(string $kind, string $change): void
    {
        $record = $this->record($kind);

        if ($change === 'grant') {
            $this->actor->revokePermissionTo($kind === 'import' ? 'import_customer' : 'export_motor::policy');
        } elseif ($change === 'inactive') {
            $this->actor->newQuery()
                ->whereKey($this->actor->id)
                ->update(['is_active' => false]);
        } elseif ($change === 'module') {
            $registry = app(ModuleRegistry::class);
            $source = config('modules.activators.file.statuses-file');
            $enabled = (new ManifestLoader(base_path('Modules')))->enabled($source, $registry);
            $statuses = json_decode(file_get_contents($source), true, 512, JSON_THROW_ON_ERROR);

            foreach ($registry->disablePlan($kind === 'import' ? 'incore' : 'motor', $enabled, cascade: true) as $key) {
                $statuses[$registry->get($key)->moduleName] = false;
            }
            $fixture = storage_path('download-module-statuses.json');
            file_put_contents($fixture, json_encode($statuses, JSON_THROW_ON_ERROR));
            config(['modules.activators.file.statuses-file' => $fixture]);
        } else {
            $this->actingAs(TestRecordSeeder::create(TenantUser::class, ['is_active' => true, 'branch_id' => 1]), 'tenant');
        }

        try {
            $this->download($kind, $record);
            self::fail('A stale or different actor downloaded saved data.');
        } catch (AuthorizationException|HttpException $exception) {
            if ($exception instanceof HttpException) {
                self::assertSame(403, $exception->getStatusCode());
            } else {
                self::assertInstanceOf(AuthorizationException::class, $exception);
            }
            self::assertNotNull($record
                ->fresh());
        }
    }

    private function record(string $kind): Import|Export
    {
        $identity = [
            'user_type' => $this->actor::class,
            'user_id' => $this->actor->id,
            'total_rows' => 1,
        ];

        if ($kind === 'import') {
            $record = Import::create([
                ...$identity,
                'file_path' => 'private.csv',
                'file_name' => 'private.csv',
                'importer' => CustomerImporter::class,
            ]);
            $record->failedRows()->create(['data' => ['name' => 'PRIVATE INPUT'], 'validation_error' => 'Review required']);

            return $record;
        }
        $record = Export::create([
            ...$identity,
            'file_disk' => 'local',
            'file_name' => 'private',
            'exporter' => MotorPolicyExporter::class,
        ]);
        Storage::disk('local')->put($record
            ->getFileDirectory() . '/headers.csv', "policy_number\n");
        Storage::disk('local')->put($record
            ->getFileDirectory() . '/0001.csv', "PRIVATE POLICY\n");

        return $record;
    }

    private function download(string $kind, Import|Export $record): StreamedResponse
    {
        return $kind === 'import'
            ? app(DownloadImportFailureCsv::class)($record)
            : app(DownloadExport::class)(Request::create('/export', 'GET', ['format' => 'csv']), $record);
    }
}
