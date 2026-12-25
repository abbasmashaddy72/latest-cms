<?php

declare(strict_types=1);

namespace Modules\IAM\Tests\Feature;

use Modules\IAM\Mail\TenantWelcomeMail;
use Tests\TestCase;

class PlatformWelcomeSenderTest extends TestCase
{
    public function test_welcome_mail_does_not_use_the_tenant_company_as_sender(): void
    {
        config([
            'custom.central_name' => 'Insure360 Platform',
            'mail.from.name' => null,
            'mail.from.address' => 'platform@example.test',
        ]);
        $mail = new TenantWelcomeMail(
            'Example Tenant',
            'Recipient',
            'recipient@example.test',
            'https://tenant.example.test/setup',
            'https://tenant.example.test',
            'https://tenant.example.test/insure360/login',
        );
        self::assertSame('platform@example.test', $mail->envelope()->from->address);
        self::assertSame('Insure360 Platform', $mail->envelope()->from->name);
    }
}
