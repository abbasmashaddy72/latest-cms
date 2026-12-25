<?php

declare(strict_types=1);

namespace Modules\Base\Enums;

/** Shared Horizon queue names; connections remain responsible for tenancy isolation. */
enum QueueName: string
{
    case Provisioning = 'provisioning';
    case AI = 'ai';
    case Imports = 'imports';
    case Exports = 'exports';
    case Reports = 'reports';
    case Low = 'low';
    case Critical = 'critical';
    case Mail = 'mail';
    case Notifications = 'notifications';
    case Default = 'default';
    case Long = 'long';
    case Payments = 'payments';

    /** Preserve single-default-worker installations while allowing Horizon categorization. */
    public function onDefaultConnection(): string
    {
        return config('queue.default') === 'redis' ? $this->value : self::Default->value;
    }
}
