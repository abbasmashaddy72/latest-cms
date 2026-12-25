<?php

declare(strict_types=1);

namespace Modules\Base\Models\Concerns;

use Spatie\Activitylog\Models\Concerns\LogsActivity;

/**
 * Optional Eloquent activity logging only. Mandatory security and grant audits
 * are independent and must not be suppressed by this hook.
 */
trait ConfiguresModelActivity
{
    use LogsActivity {
        shouldLogEvent as private activityShouldLogEvent;
    }

    protected function shouldLogActivity(): bool
    {
        return false;
    }

    protected function shouldLogEvent(string $eventName): bool
    {
        return $this->shouldLogActivity() && $this->activityShouldLogEvent($eventName);
    }
}
