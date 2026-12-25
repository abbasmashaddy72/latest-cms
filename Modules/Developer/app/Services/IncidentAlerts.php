<?php

declare(strict_types=1);

namespace Modules\Developer\Services;

use Illuminate\Support\Facades\Cache;
use Modules\Base\Contracts\OperationalAlert;
use Modules\Developer\Models\Issue;

class IncidentAlerts
{
    public function enqueue(Issue $issue): void
    {
        if (! config('developer.alerts.enabled', false) || ! in_array($issue->severity, ['error', 'critical'], true) || in_array($issue->status, ['acknowledged', 'fixed', 'ignored'], true) || ! app()->bound(OperationalAlert::class)) {
            return;
        }
        $minutes = max(5, min(1440, (int) config('developer.alert_cooldown_minutes', 60)));
        Cache::lock('developer:incident-alert:' . $issue->id, 30)
            ->get(function () use ($issue, $minutes): void {
                $issue->refresh();

                if (in_array($issue->status, ['acknowledged', 'fixed', 'ignored'], true)) {
                    return;
                }

                $field = $issue->status === 'escalated' ? 'last_escalation_alert_at' : 'last_alert_at';

                if ($issue->{$field}?->gt(now()->subMinutes($minutes))) {
                    return;
                }
                $key = 'incident:' . $field . ':' . $issue->id . ':' . (int) floor(now()->timestamp / ($minutes * 60));

                $recipients = $issue->status === 'escalated' ? config('developer.alerts.escalation_recipient_ids', []) : config('developer.alerts.recipient_ids', []);

                if (app(OperationalAlert::class)->enqueue($issue->fingerprint, (array) $recipients, $key)) {
                    $issue->update([$field => now()]);
                }
            });
    }
}
