<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/** Offline verification complements (but does not replace) authenticated Filament browser checks. */
class TranslationIntegrityTest extends TestCase
{
    public function test_module_translations_and_panel_group_configuration_are_consistent(): void
    {
        $root = dirname(__DIR__, 4);
        $process = new Process([PHP_BINARY, $root . '/scripts/verification/audit_translations.php', '--json'], $root);
        $process->mustRun();
        $result = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame('pass', $result['status']);
        self::assertCount($result['metrics']['modules'], glob($root . '/Modules/*/module.json'));
        self::assertGreaterThan(6000, $result['metrics']['translation_references_checked']);
        self::assertCount($result['metrics']['panels_checked'], glob($root . '/app/Providers/Filament/*PanelProvider.php'));
        self::assertSame(9, $result['metrics']['central_navigation_items_checked']);
        self::assertSame(22, $result['metrics']['dynamic_ui_keys_checked']);
        self::assertGreaterThanOrEqual(300, $result['metrics']['dynamic_enum_cases_checked']);
        self::assertSame([], $result['issues']);
    }

    public function test_dynamic_enum_case_labels_resolve_and_fallback(): void
    {
        $root = dirname(__DIR__, 4);
        $process = new Process([
            PHP_BINARY,
            '-d',
            'auto_prepend_file=' . $root . '/Modules/Base/app/Contracts/HasLabel.php',
            $root . '/scripts/tests/translation-enum-runtime-smoke.php',
        ], $root);
        $process->mustRun();

        self::assertStringContainsString('Offline dynamic enum runtime smoke passed', $process->getOutput());
    }
}
