<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature\Exhaustive;

use PHPUnit\Framework\Attributes\Group;
use Tests\Support\RuntimeCases;

require_once __DIR__ . '/RegisteredResourceRuntimeBaseTestCase.php';

/** First of six deterministic workload shards. Each testcase remains independent. */
#[Group('slow')]
#[Group('exhaustive')]
final class RegisteredResourceRuntimeTest extends RegisteredResourceRuntimeBaseTestCase
{
    public static function resources(): iterable
    {
        yield from RuntimeCases::shardedSurfaces('resources', 0, 6);
    }
}
