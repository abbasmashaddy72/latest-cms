<?php

declare(strict_types=1);

namespace Modules\IAM\Tests\Feature;

use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;
use Mockery\MockInterface;
use Modules\Base\Tests\Concerns\PortalSupportFixtures;
use Modules\Comms\Contracts\EmailTransport;
use Modules\Comms\Services\ConfiguredEmailTransport;
use Modules\Comms\Tests\Concerns\SeedsEmailSettings;
use Modules\IAM\Mail\TenantWelcomeMail;
use Modules\IAM\Models\AccountSetupIntent;
use Modules\IAM\Models\TenantUser;
use Modules\IAM\Services\AccountSetupDelivery;
use Modules\IAM\Services\TenantAccessMailService;
use Modules\InCore\Models\Customer;
use Modules\InCore\Models\SubAgent;
use Modules\Tenant\Services\TenantContext;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\TestRecordSeeder;
use Tests\TestCase;
use Throwable;

class AccountSetupTransportTest extends TestCase
{
    use PortalSupportFixtures;
    use SeedsEmailSettings;

    public static function externalAccounts(): array
    {
        return [[Customer::class, 'customer'], [SubAgent::class, 'sub-agent']];
    }

    public function test_internal_setup_uses_central_sender_restores_tenant_context_and_does_not_replay(): void
    {
        $this->configureSenders();
        $tenantId = (string) tenant('id');
        $before = config()->all();
        $user = TenantUser::where('email', tenant('company_email'))->firstOrFail();
        $intent = $this->internalIntent();
        $observed = [];
        $transportState = new class
        {
            public ?string $failure = null;
        };
        $this->transport()
            ->shouldReceive('send')
            ->once()
            ->andReturnUsing(function (Mailable $message, string $recipient) use (&$observed, $transportState): void {
                $transport = app(ConfiguredEmailTransport::class);
                $observed = [
                    'tenant' => app(TenantContext::class)->id(),
                    'from' => $transport->configuration()['mail.from.address'] ?? null,
                ];

                try {
                    $transport->send($message, $recipient);
                } catch (Throwable $exception) {
                    $transportState->failure = $exception::class . ': ' . $exception->getMessage();

                    throw $exception;
                }
            });
        $delivery = app(AccountSetupDelivery::class);
        $delivery->relay($intent->id);
        $delivery->relay($intent->id);
        self::assertSame(['tenant' => null, 'from' => 'central@example.test'], $observed);
        self::assertNull($transportState->failure);
        self::assertSame('accepted', $intent->fresh()->status);
        self::assertSame($tenantId, app(TenantContext::class)->id());
        self::assertSame($before, config()->all());
        Mail::assertSent(TenantWelcomeMail::class, fn ($message): bool => $message->hasTo($user->email) && str_contains($message->setupUrl, '/insure360/password-reset/reset?'));
    }

    #[DataProvider('externalAccounts')]
    public function test_external_setup_uses_tenant_sender_and_panel_bound_token(string $class, string $panel): void
    {
        $this->configureSenders();
        $user = TestRecordSeeder::create($class, [
            'email' => $panel . '@example.test',
            'password' => null,
            'is_active' => true,
        ]);
        $intent = $this->intent($class, (string) $user->id);
        $tenantId = (string) tenant('id');
        $before = config('mail');
        $this->transport()
            ->shouldReceive('send')
            ->once()
            ->andReturnUsing(function (Mailable $message, string $recipient) use ($tenantId): void {
                self::assertSame($tenantId, app(TenantContext::class)->id());
                $transport = app(ConfiguredEmailTransport::class);
                self::assertSame('tenant@example.test', $transport->configuration()['mail.from.address']);
                $transport->send($message, $recipient);
            });
        app(AccountSetupDelivery::class)->relay($intent->id);
        self::assertSame('accepted', $intent->fresh()->status);
        self::assertSame($before, config('mail'));
        Mail::assertSent(TenantWelcomeMail::class, fn ($message): bool => $message->hasTo($user->email) && str_contains($message->setupUrl, '/' . $panel . '/password-reset/reset?'));
    }

    public function test_changed_credentials_require_review_without_transmitting(): void
    {
        $user = TestRecordSeeder::create(Customer::class, ['password' => null, 'is_active' => true]);
        $intent = $this->intent(Customer::class, (string) $user->id);
        $user->update(['password' => 'Changed-credential-for-this-fixture']);
        $this->transport()->shouldNotReceive('send');
        app(AccountSetupDelivery::class)->relay($intent->id);
        self::assertSame('review', $intent->fresh()->status);
        self::assertSame('account_authority_changed', $intent->fresh()->failure_code);
    }

    public function test_uncertain_internal_delivery_is_not_replayed_and_restores_scope(): void
    {
        $user = TenantUser::where('email', tenant('company_email'))->firstOrFail();
        $intent = $this->internalIntent();
        $before = config()->all();
        $tenantId = (string) tenant('id');
        $this->transport()
            ->shouldReceive('send')
            ->once()
            ->andThrow(new RuntimeException('SMTP fixture private detail'));
        $delivery = app(AccountSetupDelivery::class);
        $delivery->relay($intent->id);
        $delivery->relay($intent->id);
        self::assertSame('review', $intent->fresh()->status);
        self::assertSame('transport_outcome_uncertain', $intent->fresh()->failure_code);
        self::assertStringNotContainsString('private detail', json_encode($intent->fresh()->history, JSON_THROW_ON_ERROR));
        self::assertSame($tenantId, app(TenantContext::class)->id());
        self::assertSame($before, config()->all());
    }

    public function test_wrong_panel_broker_is_rejected_before_transport(): void
    {
        $this->transport()->shouldNotReceive('send');
        $this->expectException(RuntimeException::class);
        app(TenantAccessMailService::class)->deliverInvitation(TenantUser::firstOrFail(), 'tenant', 'customer_users');
    }

    private function configureSenders(): void
    {
        app(TenantContext::class)->central(fn () => $this->seedEmailSettings([
            'is_active' => true,
            'from_address' => 'central@example.test',
            'sender_name' => 'Central sender',
        ]));
        $this->seedEmailSettings([
            'is_active' => true,
            'from_address' => 'tenant@example.test',
            'sender_name' => 'Tenant sender',
        ]);
    }

    private function intent(string $class, string $id): AccountSetupIntent
    {
        return AccountSetupIntent::where('account_type', $class)
            ->where('account_id', $id)
            ->where('status', 'pending')
            ->firstOrFail();
    }

    private function internalIntent(): AccountSetupIntent
    {
        // Testing provisioning deliberately sends no production invitations.
        // Request the workflow explicitly; the fixture queue is faked so relay
        // assertions exercise transport and replay protection independently.
        $user = TenantUser::where('email', tenant('company_email'))->firstOrFail();
        app(TenantAccessMailService::class)->sendCurrentTenantInvitation($user);

        return $this->intent(TenantUser::class, (string) $user->id);
    }

    private function transport(): MockInterface
    {
        $mock = $this->mock(EmailTransport::class);
        $mock->shouldReceive('configuration')->andReturnUsing(fn (): array => app(ConfiguredEmailTransport::class)->configuration());

        return $mock;
    }
}
