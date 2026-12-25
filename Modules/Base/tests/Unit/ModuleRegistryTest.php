<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Unit;

use InvalidArgumentException;
use LogicException;
use Modules\Base\Modules\ModuleDefinition;
use Modules\Base\Modules\ModuleRegistry;
use PHPUnit\Framework\TestCase;

class ModuleRegistryTest extends TestCase
{
    public function test_manifest_display_names_and_icons_survive_legacy_provider_contributions(): void
    {
        $registry = new ModuleRegistry;
        $registry->register(new ModuleDefinition('api', 'API Infrastructure', icon: 'heroicon-o-code-bracket', displayName: 'API Infrastructure'));
        $registry->contribute(new ModuleDefinition('api', 'Legacy provider label', icon: 'legacy-icon'));
        self::assertSame('API Infrastructure', $registry->get('api')->label);
        self::assertSame('API Infrastructure', $registry->get('api')->displayName);
        self::assertSame('heroicon-o-code-bracket', $registry->get('api')->icon);
        $registry = new ModuleRegistry;
        $registry->register(new ModuleDefinition('api', 'Legacy manifest'));
        $registry->contribute(new ModuleDefinition('api', 'Existing provider fallback', icon: 'legacy-icon'));
        self::assertSame('Existing provider fallback', $registry->get('api')->label);
    }

    public function test_defaults_expand_dependencies_once(): void
    {
        $registry = new ModuleRegistry;
        $registry->register(new ModuleDefinition('iam', 'Identity', permissions: ['user.view']));
        $registry->register(new ModuleDefinition('hrm', 'HR', dependencies: ['iam'], permissions: ['employee.view']));
        self::assertSame([
            'iam',
            'hrm',
        ], $registry->resolve([
            'hrm',
            'iam',
        ]));
        self::assertSame([
            'user.view',
            'employee.view',
        ], $registry->permissions(['hrm']));
    }

    public function test_validated_graph_is_invalidated_after_a_new_module_registration(): void
    {
        $registry = new ModuleRegistry;
        $registry->register(new ModuleDefinition('base', 'Base'));
        $registry->validate();
        $registry->validate();
        $registry->register(new ModuleDefinition('broken', 'Broken', requires: ['missing']));

        $this->expectException(InvalidArgumentException::class);
        $registry->validate();
    }

    public function test_unknown_keys_cannot_be_invented(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new ModuleRegistry)
            ->resolve(['invented']);
    }

    public function test_cycles_fail_predictably(): void
    {
        $registry = new ModuleRegistry;
        $registry->register(new ModuleDefinition('first', 'First', dependencies: ['second']));
        $registry->register(new ModuleDefinition('second', 'Second', dependencies: ['first']));
        $this->expectException(LogicException::class);
        $registry->resolve(['first']);
    }

    public function test_duplicate_registration_is_rejected(): void
    {
        $registry = new ModuleRegistry;
        $registry->register(new ModuleDefinition('hrm', 'HR'));
        $this->expectException(LogicException::class);
        $registry->register(new ModuleDefinition('hrm', 'Other'));
    }
}
