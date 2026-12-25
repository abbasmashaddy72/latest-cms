<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Modules\Developer\Console\Commands\CheckAndManageLabels;
use Modules\Developer\Developer\PhpLanguageFiles;
use Modules\Developer\Developer\SourceDiscovery;
use ReflectionMethod;
use ReflectionProperty;
use Tests\TestCase;

class DeveloperToolingTest extends TestCase
{
    public function test_translation_generation_and_pruning_use_the_registered_module_namespace_in_any_case(): void
    {
        $command = app(CheckAndManageLabels::class);
        $owner = new ReflectionMethod($command, 'moduleFromPath');
        self::assertSame('Filament', $owner->invoke($command, module_path('Filament', 'lang/en/actions.php')));
        $qualify = new ReflectionMethod($command, 'qualifiedKey');
        self::assertSame('filament-infrastructure::actions.modal.close', $qualify->invoke($command, 'Filament', 'actions.modal.close'));
        self::assertSame('filament-infrastructure::actions.modal.close', $qualify->invoke($command, 'filament', 'actions.modal.close'));
        self::assertSame('cms::labels.name', $qualify->invoke($command, 'CMS', 'labels.name'));
        self::assertSame('cms::labels.name', $qualify->invoke($command, 'cms', 'labels.name'));
        $ignored = new ReflectionProperty($command, 'ignoredPathFragments');
        self::assertNotContains('/Modules/CMS/', $ignored->getValue($command));
    }

    public function test_language_writer_handles_quotes_unicode_arrays_and_unchanged_files(): void
    {
        $directory = sys_get_temp_dir() . '/insure360-lang-' . Str::uuid();
        $path = $directory . '/en/labels.php';
        $values = [
            'quote' => "Client's \\ folder",
            'unicode' => '₹ नमस्ते',
            'nested' => ['greeting' => "Hello\nworld"],
            'list' => [
                'one',
                'two',
            ],
            'enabled' => false,
        ];

        try {
            $files = new PhpLanguageFiles;
            self::assertTrue($files->write($path, $values));
            self::assertEquals($values, $files->load($path));
            self::assertFalse($files->write($path, $values));
            self::assertStringNotContainsString('array (', File::get($path));
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_module_discovery_understands_infrastructure_aliases_and_included_cms(): void
    {
        $discovery = new SourceDiscovery;
        self::assertSame(module_path('Filament'), $discovery->moduleDirectory('filament-infrastructure', config('developer_tools.translation_namespaces')));
        self::assertSame(module_path('CMS'), $discovery->moduleDirectory('CMS'));
        self::assertNotEmpty($discovery->files([module_path('Base', 'app/Settings')], ['php']));
    }

    public function test_scheduled_artisan_commands_are_registered(): void
    {
        preg_match_all('/Schedule::command\([\'\"]([^\'\"]+)/', File::get(base_path('routes/console.php')), $matches);
        self::assertNotEmpty($matches[1]);
        $commands = Artisan::all();

        foreach ($matches[1] as $command) {
            self::assertArrayHasKey(explode(' ', $command)[0], $commands, 'Unregistered scheduled command: ' . $command);
        }
    }
}
