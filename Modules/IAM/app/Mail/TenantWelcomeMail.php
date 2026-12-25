<?php

declare(strict_types=1);

namespace Modules\IAM\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Modules\Comms\Contracts\EmailPresentation;

class TenantWelcomeMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(public readonly string $companyName, public readonly string $recipientName, public readonly string $email, public readonly string $setupUrl, public readonly string $domainUrl, public readonly string $loginUrl, public readonly string $primaryColor = '#2563EB') {}

    public function envelope(): Envelope
    {
        $platformName = (string) config('custom.central_name', 'Advancerex');

        return new Envelope(from: new Address(address: (string) config('mail.from.address'), name: (string) (config('mail.from.name') ?: $platformName)), subject: "Your {$this->companyName} {$platformName} account is ready");
    }

    public function content(): Content
    {
        return new Content(view: 'iam::emails.tenant-welcome', with: [
            'platformName' => (string) config('custom.central_name', 'Advancerex'),
            'companyName' => $this->companyName,
            'recipientName' => $this->recipientName,
            'email' => $this->email,
            'setupUrl' => $this->setupUrl,
            'domainUrl' => $this->domainUrl,
            'loginUrl' => $this->loginUrl,
            'primaryColor' => $this->primaryColor,
            'emailFooter' => tenancy()->initialized && app()->bound(EmailPresentation::class) ? app(EmailPresentation::class)->footer() : '',
        ]);
    }
}
