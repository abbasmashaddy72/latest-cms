<?php

declare(strict_types=1);

namespace Modules\Developer\Services;

use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Modules\Base\Diagnostics\Diagnostics;
use Modules\Developer\Filament\Central\Resources\IssueResource;
use Modules\Developer\Mail\IssueLifecycleMail;
use Modules\Developer\Models\Issue;
use Modules\Developer\Models\IssueDelivery;
use Modules\Base\Contracts\ModuleAccess;
use Throwable;

class IssueEmails
{
    /** @return array{to: ?string, cc: array<int, string>} */
    public function recipients(): array
    {
        $to = $this->address(config('developer.issue_email.to'));
        $cc = [];
        $raw = config('developer.issue_email.cc', []);

        foreach (is_array($raw) ? $raw : explode(',', (string) $raw) as $candidate) {
            $address = $this->address($candidate);

            if ($address !== null && strtolower($address) !== strtolower($to ?? '')) {
                $cc[strtolower($address)] = $address;
            }
        }

        return ['to' => $to, 'cc' => array_values($cc)];
    }

    public function send(int $id): void
    {
        $recipients = $this->recipients();

        if (config('developer.issue_email.enabled', false) !== true || $recipients['to'] === null
            || ! app(ModuleAccess::class)->decide('developer')->allowed()) {
            IssueDelivery::query()
                ->whereKey($id)
                ->whereIn('status', ['pending', 'queued', 'blocked'])
                ->update(['status' => 'blocked', 'failure_code' => 'email_disabled_or_recipient_invalid']);

            return;
        }
        $claim = (string) Str::uuid();
        $delivery = (new IssueDelivery)
            ->getConnection()
            ->transaction(function () use ($id, $claim): ?IssueDelivery {
                $delivery = IssueDelivery::query()
                    ->whereKey($id)
                    ->lockForUpdate()
                    ->first();

                // An interrupted send may already have reached the provider. Never resend it automatically.
                if ($delivery === null || ! in_array($delivery->status, ['pending', 'queued', 'blocked'], true)) {
                    return null;
                }
                $delivery->update([
                    'status' => 'sending',
                    'claim_token' => $claim,
                    'claimed_until' => now()->addSeconds(90),
                    'failure_code' => null,
                ]);

                return $delivery;
            }, 3);

        if ($delivery === null) {
            return;
        }
        $transportAttempted = false;

        try {
            $issue = Issue::query()->findOrFail($delivery->developer_issue_id);

            if ($delivery->analysis_id !== null && ! $issue->getConnection()->table('issue_analyses')->where('id', $delivery->analysis_id)->where('developer_issue_id', $issue->id)->exists()) {
                $delivery->update([
                    'status' => 'cancelled',
                    'claim_token' => null,
                    'claimed_until' => null,
                    'failure_code' => 'analysis_unavailable',
                ]);

                return;
            }
            $url = IssueResource::getUrl('view', ['record' => $issue->id], panel: 'central');
            $mail = new IssueLifecycleMail($delivery->event, (int) $issue->id, (string) $issue->severity, (string) $issue->module, $url, $delivery->event_key);
            $transportAttempted = true;
            $sent = Mail::mailer(config('developer.issue_email.mailer'))->to($recipients['to'])->cc($recipients['cc'])->send($mail);

            if ($sent === null) {
                IssueDelivery::query()
                    ->whereKey($id)
                    ->where('claim_token', $claim)
                    ->update([
                        'status' => 'cancelled',
                        'claim_token' => null,
                        'claimed_until' => null,
                        'failure_code' => 'mail_delivery_cancelled',
                    ]);

                return;
            }
            IssueDelivery::query()
                ->whereKey($id)
                ->where('claim_token', $claim)
                ->update([
                    'status' => 'sent',
                    'sent_at' => now(),
                    'claim_token' => null,
                    'claimed_until' => null,
                ]);
            Diagnostics::record('developer', 'issue_email', 'issue.email_sent', fn (): array => ['result' => 'accepted_by_transport'], 'info');
        } catch (Throwable $exception) {
            if (! $transportAttempted) {
                IssueDelivery::query()
                    ->whereKey($id)
                    ->where('claim_token', $claim)
                    ->update([
                        'status' => 'queued',
                        'claim_token' => null,
                        'claimed_until' => null,
                        'failure_code' => 'email_preparation_failed',
                    ]);

                throw $exception;
            }
            IssueDelivery::query()
                ->whereKey($id)
                ->where('claim_token', $claim)
                ->update([
                    'status' => 'delivery_uncertain',
                    'failure_code' => 'transport_outcome_requires_review',
                    'claim_token' => null,
                    'claimed_until' => null,
                ]);
            app(IssueWorkflow::class)->operationalFailure('issue.email_failed', $exception);
        }
    }

    private function address(mixed $address): ?string
    {
        if (! is_string($address) || strpbrk($address, "\r\n") !== false) {
            return null;
        }
        $address = trim($address);

        return strlen($address) <= 254 && filter_var($address, FILTER_VALIDATE_EMAIL) ? $address : null;
    }
}
