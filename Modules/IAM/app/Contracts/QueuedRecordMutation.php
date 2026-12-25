<?php

declare(strict_types=1);

namespace Modules\IAM\Contracts;

use Illuminate\Support\Collection;

/** Trusted owner-bound port; payload selects records and never names an arbitrary executable class. */
interface QueuedRecordMutation
{
    public function apply(Collection $authorizedRecords): void;
}
