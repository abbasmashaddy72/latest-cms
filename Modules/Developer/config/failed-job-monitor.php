<?php

declare(strict_types=1);

use Spatie\FailedJobMonitor\Notifiable;
use Spatie\FailedJobMonitor\Notification;

$mailRecipients = array_values(array_filter(array_map('trim', explode(',', (string) env('FAILED_JOB_MONITOR_MAIL_TO', '')))));

return [
    /*
     * Whether the failed job monitor is enabled. Set to false in your .env
     * (FAILED_JOB_MONITOR_ENABLED=false) to disable notifications.
     */
    'enabled' => env('FAILED_JOB_MONITOR_ENABLED', true),

    /*
     * The notification that will be sent when a job fails.
     */
    'notification' => Notification::class,
    /*
     * The notifiable to which the notification will be sent. The default
     * notifiable will use the mail and slack configuration specified
     * in this config file.
     */
    'notifiable' => Notifiable::class,
    /*
     * By default notifications are sent for all failures. You can pass a callable to filter
     * out certain notifications. The given callable will receive the notifications. If the callable
     * return false, the notification will not be sent.
     */
    'notificationFilter' => null,
    /*
     * The channels to which the notification will be sent.
     */
    'channels' => $mailRecipients !== [] ? ['mail'] : [],
    'mail' => ['to' => $mailRecipients],
];
