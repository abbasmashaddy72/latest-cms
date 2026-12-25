<?php

declare(strict_types=1);

namespace Modules\IAM\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class CentralAccountSetupMail extends Mailable
{
    public function __construct(
        public readonly string $recipientName,
        public readonly string $email,
        public readonly string $loginUrl,
        public readonly string $setupUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Set up your Insure360 account');
    }

    public function content(): Content
    {
        return new Content(view: 'iam::emails.central-account-setup');
    }
}
