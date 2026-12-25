<?php

declare(strict_types=1);

namespace Modules\Security\Tests\Unit;

use Modules\Base\Modules\ManifestLoader;
use PHPUnit\Framework\TestCase;

class ModuleContractTest extends TestCase
{
    public function test_owned_manifest_has_an_explicit_foundation_dependency(): void
    {
        $registry = (new ManifestLoader(dirname(__DIR__, 4) . '/Modules'))->load();
        $definition = $registry->get('security');
        self::assertSame('Security', $definition->moduleName);
        self::assertContains('base', $definition->hardDependencies());
        self::assertFalse($definition->commercial);
    }
}
