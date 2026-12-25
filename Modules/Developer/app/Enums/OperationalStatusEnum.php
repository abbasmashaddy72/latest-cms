<?php

declare(strict_types=1);

namespace Modules\Developer\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;
use Illuminate\Support\Str;

/**
 * Presentation values for operational state codes across the Developer module.
 *
 * Source values remain unchanged in storage and in authorization/workflow checks.
 * This enum deliberately does not convert an unknown code into a successful state.
 */
enum OperationalStatusEnum: string implements HasColor, HasLabel
{
    case Running = 'running';
    case Working = 'working';
    case Paused = 'paused';
    case Inactive = 'inactive';
    case Active = 'active';
    case NoWorkers = 'no_workers';
    case PartiallyPaused = 'partially_paused';
    case NoActiveSupervisor = 'no_active_supervisor';
    case SupervisorsDetected = 'supervisors_detected';
    case StaleRunning = 'stale_running';
    case Queued = 'queued';
    case Pending = 'pending';
    case Reserved = 'reserved';
    case Processing = 'processing';
    case Retrying = 'retrying';
    case Released = 'released';
    case Recent = 'recent';
    case Completed = 'completed';
    case Processed = 'processed';
    case Failed = 'failed';
    case Silenced = 'silenced';
    case Open = 'open';
    case Acknowledged = 'acknowledged';
    case Escalated = 'escalated';
    case Investigating = 'investigating';
    case FixProposed = 'fix_proposed';
    case Fixed = 'fixed';
    case Ignored = 'ignored';
    case Regression = 'regression';
    case InProgress = 'in_progress';
    case Resolved = 'resolved';
    case AcceptedException = 'accepted_exception';
    case AcceptedForTesting = 'accepted_for_testing';
    case Rejected = 'rejected';
    case Superseded = 'superseded';
    case Blocked = 'blocked';
    case Stale = 'stale';
    case Missing = 'missing';
    case Unverified = 'unverified';
    case Verified = 'verified';
    case Passed = 'passed';
    case Pass = 'pass';
    case Incomplete = 'incomplete';
    case Warning = 'warning';
    case Error = 'error';
    case Critical = 'critical';
    case Emergency = 'emergency';
    case Alert = 'alert';
    case Notice = 'notice';
    case Info = 'info';
    case Improvement = 'improvement';
    case Debug = 'debug';
    case Sent = 'sent';
    case Delivered = 'delivered';
    case Unsent = 'unsent';
    case Bounced = 'bounced';
    case Cancelled = 'cancelled';
    case Canceled = 'canceled';
    case Scheduled = 'scheduled';
    case Reachable = 'reachable';
    case Unavailable = 'unavailable';
    case Denied = 'denied';
    case NotProbed = 'not_probed';
    case NotMeasured = 'not_measured';
    case Unknown = 'unknown';
    case NotRecorded = 'not_recorded';
    case NoRecentSamples = 'no_recent_samples';
    case StoredMetricsAvailable = 'stored_metrics_available';
    case RecentHeartbeat = 'recent_heartbeat';
    case StaticChecked = 'static_checked';
    case IncompleteEvidence = 'incomplete_evidence';
    case Clear = 'clear';
    case EvidenceAttached = 'evidence_attached';
    case ReadyForAcceptance = 'ready_for_acceptance';
    case BlockingFindings = 'blocking_findings';
    case RejectedForRelease = 'rejected_for_release';
    case AwaitingEvidence = 'awaiting_evidence';
    case QueuedForDelivery = 'queued_for_delivery';
    case Skipped = 'skipped';
    case Sending = 'sending';
    case DeliveryUncertain = 'delivery_uncertain';
    case ReviewRequired = 'review_required';
    case ManualVerificationRequired = 'manual_verification_required';
    case Success = 'success';
    case Healthy = 'healthy';
    case Degraded = 'degraded';
    case Unhealthy = 'unhealthy';
    case UnknownCapacity = 'unknown_capacity';

    public static function resolve(?string $status): ?self
    {
        if ($status === null || trim($status) === '') {
            return null;
        }

        $key = Str::of($status)
            ->trim()
            ->lower()
            ->replace(['-', ' '], '_')
            ->toString();

        return self::tryFrom($key);
    }

    public static function labelFor(?string $status): string
    {
        if ($status === null || trim($status) === '') {
            return '—';
        }

        return self::resolve($status)?->getLabel() ?? Str::headline($status);
    }

    public static function colorFor(?string $status): string
    {
        return self::resolve($status)?->getColor() ?? 'gray';
    }

    public function getLabel(): string
    {
        return __('developer::enum_labels.issue_status.' . $this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Running, self::Working, self::Active, self::Completed, self::Processed,
            self::Fixed, self::Resolved, self::Verified,
            self::Passed, self::Pass, self::Delivered, self::Reachable,
            self::RecentHeartbeat, self::Clear,
            self::Healthy, self::Success => 'success',

            self::Error, self::Critical, self::Emergency, self::Alert, self::Failed,
            self::Regression, self::Rejected, self::Bounced, self::Denied,
            self::Unavailable, self::NoActiveSupervisor, self::Unhealthy,
            self::Inactive, self::BlockingFindings, self::RejectedForRelease => 'danger',

            self::Paused, self::PartiallyPaused, self::NoWorkers, self::Pending,
            self::Retrying, self::Released, self::StaleRunning, self::Escalated,
            self::Blocked, self::Incomplete, self::Warning, self::AcceptedException,
            self::Stale, self::Missing, self::NoRecentSamples, self::IncompleteEvidence,
            self::AwaitingEvidence, self::Unverified, self::Unknown,
            self::Degraded, self::DeliveryUncertain, self::ReviewRequired,
            self::ManualVerificationRequired, self::UnknownCapacity => 'warning',

            self::Processing, self::Reserved, self::Queued, self::Investigating,
            self::InProgress, self::Open, self::Acknowledged, self::FixProposed,
            self::Sent, self::Scheduled, self::SupervisorsDetected, self::StoredMetricsAvailable,
            self::StaticChecked, self::Notice, self::QueuedForDelivery, self::Sending,
            self::AcceptedForTesting, self::EvidenceAttached, self::ReadyForAcceptance => 'info',

            default => 'gray',
        };
    }
}
