<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Feature;

use Illuminate\Filesystem\Filesystem;
use InvalidArgumentException;
use LogicException;
use Modules\Developer\Developer\ModuleScaffolder;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class FoundationScaffoldingTest extends TestCase
{
    private ?string $projectPath = null;

    private array $processEnvironment = [];

    public function test_generation_boots_through_real_composer_and_removes_all_surfaces_when_disabled(): void
    {
        $files = new Filesystem;
        $sharedFiles = [
            'composer.json',
            'modules_statuses.json',
            'vendor/composer/autoload_classmap.php',
            'vendor/composer/autoload_psr4.php',
            'vendor/composer/autoload_static.php',
        ];
        $originalHashes = array_map(fn (string $path): string => hash_file('sha256', base_path($path)), $sharedFiles);
        $this->projectPath = storage_path('framework/testing/generated-modules/' . bin2hex(random_bytes(16)));
        $root = $this->projectPath . '/Modules/FoundationFixture';
        $statusPath = $this->projectPath . '/modules_statuses.json';
        $this->prepareProject($files);
        $original = $files->get($statusPath);
        self::assertFalse($files->exists($root));

        try {
            $this->runProcess([PHP_BINARY, 'artisan', 'foundation:make-module', 'FoundationFixture', '--plugin', '--no-interaction']);
            self::assertSame($original, $files->get($statusPath));

            foreach ([
                'app/Contracts',
                'app/DTOs',
                'app/Actions',
                'app/Events',
                'app/Jobs',
                'app/Policies',
                'app/Filament/Resources',
                'database/migrations/tenant',
                'database/seeders',
                'resources/views',
                'lang/en',
                'routes',
                'tests/Unit',
                'tests/Feature',
                'docs',
            ] as $path) {
                self::assertDirectoryExists($root . '/' . $path);
            }
            $files->put($root . '/routes/web.php', '<?php use Illuminate\Support\Facades\Route; Route::get("/__foundation-fixture", fn () => "fixture")->name("foundation-fixture.test");');
            $files->put($root . '/lang/en/fixture.php', '<?php return ["label" => __("base::labels.owned_fixture_translation")];');
            $files->put($root . '/resources/views/fixture.blade.php', 'Owned fixture view');
            $this->composerDump();
            $disabled = $this->probe();
            self::assertTrue($disabled['provider_class']);
            self::assertTrue($disabled['plugin_class']);
            self::assertFalse($disabled['command']);
            self::assertFalse($disabled['route']);
            self::assertFalse($disabled['view']);
            self::assertFalse($disabled['config']);
            self::assertFalse($disabled['migrations']);
            self::assertSame('foundation_fixture::fixture.label', $disabled['translation']);
            $statuses = json_decode($original, true, 512, JSON_THROW_ON_ERROR);
            $statuses['FoundationFixture'] = true;
            $files->put($statusPath, json_encode($statuses, JSON_THROW_ON_ERROR));
            $enabled = $this->probe();

            foreach ([
                'command',
                'route',
                'view',
                'config',
                'migrations',
            ] as $surface) {
                self::assertTrue($enabled[$surface], $surface);
            }
            self::assertSame('Owned fixture translation', $enabled['translation']);
            $suite = $this->runProcess([
                PHP_BINARY,
                'vendor/bin/phpunit',
                $root . '/tests',
                '--no-progress',
            ]);
            self::assertStringContainsString('OK (1 test, 3 assertions)', $suite);
            $statuses['FoundationFixture'] = false;
            $files->put($statusPath, json_encode($statuses, JSON_THROW_ON_ERROR));
            self::assertSame($disabled, $this->probe());
        } finally {
            $files->deleteDirectory($this->projectPath);
            $this->projectPath = null;
        }

        clearstatcache(true);
        self::assertDirectoryDoesNotExist(base_path('Modules/FoundationFixture'));
        self::assertSame($originalHashes, array_map(fn (string $path): string => hash_file('sha256', base_path($path)), $sharedFiles));
    }

    public function test_native_module_generation_registers_the_shared_provider_and_reports_invalid_manifests_without_masking_the_exception(): void
    {
        $files = new Filesystem;
        $this->projectPath = storage_path('framework/testing/generated-modules/' . bin2hex(random_bytes(16)));
        $this->prepareProject($files);

        try {
            $this->runProcess([PHP_BINARY, 'artisan', 'module:make', 'NativeFixture', '--no-interaction']);
            $this->composerDump();
            $this->runProcess([PHP_BINARY, 'artisan', 'package:discover', '--no-interaction']);
            $list = $this->runProcess([PHP_BINARY, 'artisan', 'module:list', '--no-interaction']);
            self::assertStringContainsString('NativeFixture', $list);
            $source = $files->get($this->projectPath . '/Modules/NativeFixture/app/Providers/NativeFixtureServiceProvider.php');
            self::assertStringContainsString('use Modules\\Base\\Modules\\ModuleServiceProvider;', $source);
            $manifestPath = $this->projectPath . '/Modules/NativeFixture/module.json';
            $manifest = json_decode($files->get($manifestPath), true, flags: JSON_THROW_ON_ERROR);
            unset($manifest['key']);
            $files->put($manifestPath, json_encode($manifest, JSON_THROW_ON_ERROR));
            $process = new Process([PHP_BINARY, 'artisan', 'package:discover', '--no-interaction'], $this->projectPath, $this->processEnvironment);
            $process->run();
            $output = $process->getOutput() . $process->getErrorOutput();
            self::assertFalse($process->isSuccessful());
            self::assertStringContainsString('Invalid module permission manifest', $output);
            self::assertStringContainsString('NativeFixture/module.json', $output);
            self::assertStringNotContainsString('A facade root has not been set', $output);
        } finally {
            $files->deleteDirectory($this->projectPath);
            $this->projectPath = null;
        }
    }

    public function test_missing_dependencies_reserved_keys_and_bad_templates_fail_without_partial_modules(): void
    {
        $scaffolder = app(ModuleScaffolder::class);

        foreach ([
            [
                'FoundationMissing',
                ['not_installed'],
                [],
            ],
            [
                'InMarine',
                [],
                [],
            ],
            [
                'FoundationUnsafe',
                [],
                [['directories' => ['../outside']]],
            ],
        ] as [$name, $dependencies, $templates]) {
            try {
                $scaffolder->generate($name, $dependencies, $templates);
                self::fail('Expected generation to reject ' . $name);
            } catch (InvalidArgumentException|LogicException) {
                self::assertDirectoryDoesNotExist(base_path('Modules/' . $name));
                self::assertSame([], glob(base_path('Modules/.' . $name . '-*')));
            }
        }
    }

    private function composerDump(): void
    {
        $binary = getenv('COMPOSER_BINARY') ?: 'composer';
        $this->runProcess([
            ...(str_ends_with($binary, '.phar') ? [PHP_BINARY, $binary] : [$binary]),
            'dump-autoload',
            '--optimize',
            '--no-interaction',
        ]);
    }

    private function prepareProject(Filesystem $files): void
    {
        $files->ensureDirectoryExists($this->projectPath);

        foreach ([
            'app',
            'bootstrap',
            'config',
            'database',
            'Modules',
            'resources',
            'routes',
            'scripts',
            'tests',
            'vendor',
            'lang',
        ] as $directory) {
            if ($files->isDirectory(base_path($directory))) {
                self::assertTrue($files->copyDirectory(base_path($directory), $this->projectPath . '/' . $directory));
            }
        }

        foreach (['artisan', 'composer.json', 'composer.lock', 'modules_statuses.json', 'phpunit.xml'] as $file) {
            self::assertTrue($files->copy(base_path($file), $this->projectPath . '/' . $file));
        }

        foreach (['storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs'] as $directory) {
            $files->ensureDirectoryExists($this->projectPath . '/' . $directory);
        }

        $composerPath = $this->projectPath . '/composer.json';
        $composer = json_decode($files->get($composerPath), true, 512, JSON_THROW_ON_ERROR);
        $composer['scripts']['post-autoload-dump'] = array_values(array_filter(
            $composer['scripts']['post-autoload-dump'],
            fn (string $script): bool => $script !== '@php artisan filament:upgrade',
        ));
        $files->put($composerPath, json_encode($composer, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        $files->cleanDirectory($this->projectPath . '/bootstrap/cache');
        $iniDirectory = $this->projectPath . '/storage/framework/testing/php-ini';
        $files->ensureDirectoryExists($iniDirectory);
        $files->put($iniDirectory . '/zz-fixture-coverage.ini', "pcov.enabled=0\nlerd.devtools_flag=\"{$iniDirectory}/disabled-devtools.flag\"\n");
        $scanDirectories = array_values(array_unique(array_map(dirname(...), array_filter(array_map(trim(...), explode(',', php_ini_scanned_files() ?: ''))))));
        $this->processEnvironment = [
            'APP_ENV' => 'testing',
            'COMPOSER_ALLOW_SUPERUSER' => '1',
            'PHP_INI_SCAN_DIR' => implode(PATH_SEPARATOR, [...$scanDirectories, $iniDirectory]),
        ];
    }

    private function probe(): array
    {
        $code = <<<'PHP'
        require 'vendor/autoload.php';
        $app = require 'bootstrap/app.php';
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        $commands = Illuminate\Support\Facades\Artisan::all();
        echo json_encode([
            'provider_class' => class_exists('Modules\FoundationFixture\Providers\FoundationFixtureServiceProvider'),
            'plugin_class' => class_exists('Modules\FoundationFixture\Plugins\FoundationFixturePlugin'),
            'command' => isset($commands['foundation_fixture:status']),
            'route' => Illuminate\Support\Facades\Route::has('foundation-fixture.test'),
            'view' => view()->exists('foundation_fixture::fixture'),
            'config' => config()->has('foundation_fixture'),
            'migrations' => in_array(module_path('FoundationFixture', 'database/migrations'), app('migrator')->paths(), true),
            'translation' => trans('foundation_fixture::fixture.label'),
        ], JSON_THROW_ON_ERROR);
        PHP;

        return json_decode($this->runProcess([
            PHP_BINARY,
            '-r',
            $code,
        ]), true, 512, JSON_THROW_ON_ERROR);
    }

    private function runProcess(array $command): string
    {
        $process = new Process($command, $this->projectPath ?? base_path(), $this->processEnvironment);
        $process->setTimeout(180);
        $process->mustRun();

        return $process->getOutput();
    }
}
