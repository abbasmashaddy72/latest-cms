<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Unit;

use Modules\Developer\Enums\OperationalStatusEnum;
use Tests\TestCase;

class OperationalStatusPresentationTest extends TestCase
{
    public function test_statuses_have_consistent_labels_and_colors(): void
    {
        $this->assertSame('Running', OperationalStatusEnum::labelFor('running'));
        $this->assertSame('success', OperationalStatusEnum::colorFor('running'));
        $this->assertSame('danger', OperationalStatusEnum::colorFor('FAILED'));
        $this->assertSame('warning', OperationalStatusEnum::colorFor('stale_running'));
        $this->assertSame('gray', OperationalStatusEnum::colorFor('unrecognised_future_status'));
        $this->assertSame('Unrecognised Future Status', OperationalStatusEnum::labelFor('unrecognised_future_status'));
        $this->assertSame('gray', OperationalStatusEnum::colorFor(null));
        $this->assertSame('warning', OperationalStatusEnum::colorFor('unknown'));
        $this->assertSame('danger', OperationalStatusEnum::colorFor('blocking_findings'));
        $this->assertSame('info', OperationalStatusEnum::colorFor('ready_for_acceptance'));
    }
}
