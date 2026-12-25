<?php

declare(strict_types=1);

namespace Modules\Developer\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

class IssueLifecycleMail extends Mailable
{
    public function __construct(public readonly string $event, public readonly int $issueId, public readonly string $severity, public readonly string $module, public readonly string $reportUrl, private readonly string $eventKey) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('developer::notifications.issue_mail.' . $this->event . '.subject', ['id' => $this->issueId]));
    }

    public function content(): Content
    {
        return new Content(view: 'developer::mail.issue-lifecycle');
    }

    public function headers(): Headers
    {
        return new Headers(messageId: 'insure360-' . $this->eventKey . '@diagnostics.invalid');
    }
}
