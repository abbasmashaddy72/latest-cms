<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Modules\AI\Models\AiCreditTransaction;
use Modules\Base\Tests\Concerns\TenantTestFixtures;
use Modules\Tenant\Models\Tenant;
use RuntimeException;
use Tests\TestCase;

class BrowserFixtureCommandSafetyTest extends TestCase
{
    use TenantTestFixtures;

    public function test_fixture_command_rejects_nonlocal_execution_before_creating_records_or_files(): void
    {
        $before = Tenant::count();

        try {
            Artisan::call('browser:fixtures', ['--apply' => true, '--no-interaction' => true]);
            self::fail('Fixture preparation requires the local environment.');
        } catch (RuntimeException $exception) {
            self::assertSame('Browser fixtures require local central context.', $exception->getMessage());
        }
        self::assertSame($before, Tenant::count());
        self::assertDirectoryDoesNotExist(storage_path('framework/testing/browser-fixtures'));
    }

    public function test_invalid_batch_sizes_fail_before_any_fixture_or_credit_is_created(): void
    {
        $before = Tenant::count();
        app()->instance('env', 'local');

        try {
            foreach (['', '0', '1', '100', '10.5', '2,2', '2,10,15,21,2', 'invalid'] as $sizes) {
                try {
                    Artisan::call('browser:fixtures', [
                        '--existing-tenant' => true,
                        '--domain' => 'not-created.example.test',
                        '--batch-sizes' => $sizes,
                        '--apply' => true,
                        '--no-interaction' => true,
                    ]);
                    self::fail('Invalid fixture batch sizes must not prepare a tenant.');
                } catch (ValidationException $exception) {
                    self::assertNotEmpty($exception->errors());
                }
            }
        } finally {
            app()->instance('env', 'testing');
        }
        self::assertSame($before, Tenant::count());
        self::assertSame(0, AiCreditTransaction::count());
        self::assertDirectoryDoesNotExist(storage_path('framework/testing/browser-fixtures'));
    }

    public function test_preview_accepts_the_required_batch_sizes_without_preparing_an_existing_tenant(): void
    {
        $tenant = $this->phaseTenant('browserfixturepreview', ['health', 'ai']);
        $before = $tenant->fresh()->getRawOriginal();
        $count = Tenant::count();
        $credits = AiCreditTransaction::count();
        app()->instance('env', 'local');

        try {
            foreach (['2', '10', '15', '21', '2,10,15,21'] as $sizes) {
                $this->artisan('browser:fixtures', [
                    '--existing-tenant' => true,
                    '--domain' => 'browserfixturepreview.example.test',
                    '--batch-sizes' => $sizes,
                    '--no-interaction' => true,
                ])
                    ->expectsOutputToContain('Preview only: dedicated fixture browserfixturepreview.example.test; plan ')
                    ->assertSuccessful();
            }
        } finally {
            app()->instance('env', 'testing');
        }
        self::assertSame($count, Tenant::count());
        self::assertSame($before, $tenant->fresh()->getRawOriginal());
        self::assertSame($credits, AiCreditTransaction::count());
        self::assertFalse(tenancy()->initialized);
        self::assertDirectoryDoesNotExist(storage_path('framework/testing/browser-fixtures'));
    }

    public function test_policy_directory_preview_requires_distinct_pdfs_and_leaves_source_bytes_untouched(): void
    {
        $this->phaseTenant('browserfixturepreview', ['health', 'ai']);
        $directory = storage_path('testing-policy-corpus');
        File::ensureDirectoryExists($directory, 0700);
        $firstPdf = "%PDF-1.4\n% approved fixture\n%%EOF";
        foreach (range(1, 4) as $index) {
            File::put($directory . "/policy-{$index}.pdf", $firstPdf);
        }
        $arguments = [
            '--existing-tenant' => true,
            '--domain' => 'browserfixturepreview.example.test',
            '--policy-directory' => $directory,
            '--no-interaction' => true,
        ];
        app()->instance('env', 'local');

        try {
            try {
                Artisan::call('browser:fixtures', $arguments);
                self::fail('Duplicate PDF bytes must not fill separate upload slots.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString('4 distinct, unused PDFs', $exception->getMessage());
            }
            foreach (range(2, 4) as $index) {
                File::put($directory . "/policy-{$index}.pdf", $firstPdf . $index);
            }
            $this->artisan('browser:fixtures', $arguments)->assertSuccessful();
            self::assertSame($firstPdf, File::get($directory . '/policy-1.pdf'));
            self::assertDirectoryDoesNotExist(storage_path('framework/testing/browser-fixtures'));
        } finally {
            app()->instance('env', 'testing');
            File::deleteDirectory($directory);
        }
    }
}
