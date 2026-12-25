<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature\Exhaustive;

use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/RegisteredPageWidgetSurfaceRuntimeBaseTestCase.php';

/** Workload shard 4/6; inherited tests retain their original assertions. */
#[Group('slow')]
#[Group('exhaustive')]
final class RegisteredPageWidgetSurfaceRuntimeShard3Test extends RegisteredPageWidgetSurfaceRuntimeBaseTestCase
{
    protected const SHARD = 3;
}
