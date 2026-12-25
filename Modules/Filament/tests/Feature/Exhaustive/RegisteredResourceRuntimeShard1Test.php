<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature\Exhaustive;

use PHPUnit\Framework\Attributes\Group;
use Tests\Support\RuntimeCases;

require_once __DIR__ . '/RegisteredResourceRuntimeBaseTestCase.php';

/** Independent ParaTest scheduling unit 2/6 for resource runtime coverage. */
#[Group('slow')]
#[Group('exhaustive')]
final class RegisteredResourceRuntimeShard1Test extends RegisteredResourceRuntimeBaseTestCase
{
    public static function resources(): iterable
    {
        yield from RuntimeCases::shardedSurfaces('resources', 1, 6);
    }
}
