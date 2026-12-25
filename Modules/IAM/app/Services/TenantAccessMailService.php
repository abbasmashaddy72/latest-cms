<?php

declare(strict_types=1);

namespace Modules\IAM\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Modules\Comms\Contracts\ConfigurationTestSender;
use Modules\Comms\Contracts\EmailTransport;
use Modules\Comms\DTOs\ConfigurationTestRequest;
use Modules\Filament\Support\PanelIds;
use Modules\Filament\Themes\ThemeRegistry;
use Modules\IAM\Contracts\AccountInvitation;
use Modules\IAM\Mail\TenantWelcomeMail;
use Modules\IAM\Models\BaseUser;
use Modules\IAM\Models\TenantUser;
use Modules\IAM\Plugins\IAMPlugin;
use Modules\Tenant\Contracts\TenantAccess;
use Modules\Tenant\Models\Tenant;
use Modules\Tenant\Services\TenantContext;
use Modules\Tenant\Settings\ThemeSettings;
use RuntimeException;

class TenantAccessMailService implements AccountInvitation, TenantAccess
{
    private const GENERATED_PASSWORD_LENGTH = 16;

    public function generatePassword(): string
    {
        return Str::password(self::GENERATED_PASSWORD_LENGTH);
    }

    public function sendCurrentTenantInvitation(TenantUser $user): void
    {
        $this->currentTenant();
        $this->resetMailManager();
        $this->sendCredentials(user: $user);
    }

    public function sendTestEmail(Tenant $tenant, ?string $recipient = null): string
    {
        return $this->runForTenant($tenant, function () use ($tenant, $recipient): string {
            $recipient = Str::lower(trim($recipient ? $recipient : (string) $tenant->company_email));

            if (blank($recipient)) {
                throw new RuntimeException('A recipient email address is required to send a test email.');
            }
            $domainUrl = $this->tenantDomainUrl($tenant);
            $primaryColor = $this->tenantPrimaryColor();
            app(TenantContext::class)->central(fn () => app(ConfigurationTestSender::class)->sendTest(new ConfigurationTestRequest((string) $tenant->company_name, $recipient, $domainUrl, $primaryColor)));

            return $recipient;
        });
    }

    public function resetSuperAdminPasswordAndSend(Tenant $tenant): string
    {
        return $this->runForTenant($tenant, function () use ($tenant): string {
            $email = $this->tenantCompanyEmail($tenant);
            $superAdmin = $this->findSuperAdmin($email);

            if (! $superAdmin) {
                throw new RuntimeException('Tenant Super Admin user was not found. Seed the tenant database before resending credentials.');
            }
            DB::transaction(function () use ($superAdmin, $email): void {
                $superAdmin->forceFill([
                    'email' => $email,
                    'is_active' => true,
                    'email_verified_at' => $superAdmin->email_verified_at ?? now(),
                ]);
                $superAdmin->save();
            });

            // Issue the setup intent only after the user update commits.
            // No mail is sent inside the tenant database transaction.
            $this->sendCredentials(user: $superAdmin);

            return $email;
        });
    }

    public function sendInvitation(Authenticatable&CanResetPassword $user, string $panelId, string $broker): void
    {
        app(AccountSetupDelivery::class)->request($user, $panelId, $broker);
    }

    public function deliverInvitation(Authenticatable&CanResetPassword $user, string $panelId, string $broker): void
    {
        $tenant = $this->currentTenant();
        $this->resetMailManager();
        $domainUrl = $this->tenantDomainUrl($tenant);
        // Historical pending account-setup intents can still contain the removed
        // tenant panel ID. Resolve them to the same tenant guard and broker.
        $resolvedPanelId = $panelId === 'tenant' && $user instanceof TenantUser
            ? PanelIds::TENANT : $panelId;
        $panel = IAMPlugin::getPanel($resolvedPanelId);

        if ($panel->getAuthPasswordBroker() !== $broker) {
            throw new RuntimeException('The invitation panel and password broker must agree.');
        }
        $provider = config('auth.passwords.' . $broker . '.provider');
        $modelClass = config('auth.providers.' . $provider . '.model');
        $accountTenantId = $user instanceof BaseUser ? $user->authorizationTenantId() : $user->authorizationContextId();
        abort_unless($user::class === $modelClass && $accountTenantId === (string) $tenant->getTenantKey(), 403);
        $user = $user->newQuery()
            ->whereKey($user->getKey())
            ->where('is_active', true)
            ->firstOrFail();
        abort_unless($user->canAccessPanel($panel), 403);
        $loginUrl = $domainUrl . '/' . trim($panel->getPath(), '/') . '/login';
        $token = Password::broker($broker)->createToken($user);
        $urls = clone app('url');
        $urls->forceRootUrl($domainUrl);
        $urls->forceScheme(parse_url($domainUrl, PHP_URL_SCHEME));
        $setupUrl = $urls->temporarySignedRoute($panel->generateRouteName('auth.password-reset.reset'), now()->addMinutes((int) config("auth.passwords.{$broker}.expire", 60)), [
            'token' => $token,
            'email' => $user->email,
        ]);
        $message = new TenantWelcomeMail(companyName: (string) $tenant->company_name, recipientName: filled($user->name) ? (string) $user->name : 'Super Admin', email: (string) $user->email, setupUrl: $setupUrl, domainUrl: $domainUrl, loginUrl: $loginUrl, primaryColor: $this->tenantPrimaryColor());
        abort_unless($user->getConnection()->transactionLevel() === 0, 409);

        $send = static function () use ($message, $user): void {
            app(EmailTransport::class)->send($message, $user->email);
        };

        if ($user instanceof TenantUser) {
            app(TenantContext::class)->central($send);
        } else {
            // External customer/sub-agent invitations use the current tenant's
            // sender and remain in tenant context throughout transmission.
            $send();
        }
    }

    private function runForTenant(Tenant $tenant, callable $callback): mixed
    {
        $tenant = Tenant::query()->findOrFail($tenant->getKey());
        $tenant->requireProvisioned();

        try {
            return $tenant
                ->run(function () use ($callback): mixed {
                    $this->resetMailManager();

                    return $callback();
                });
        } finally {
            // TenantConfig restores the central mail configuration after run().
            // Clear any cached tenant mailer so later central mail uses central settings.
            $this->resetMailManager();
        }
    }

    private function resetMailManager(): void
    {
        $manager = app('mail.manager');

        $manager->forgetMailers();
    }

    private function sendCredentials(TenantUser $user): void
    {
        $this->sendInvitation($user, 'insure360', 'tenant_users');
    }

    private function findSuperAdmin(string $companyEmail): ?TenantUser
    {
        return TenantUser::query()->where('email', $companyEmail)->first() ?? TenantUser::query()
            ->whereHas('roles', fn ($query) => $query->where('name', 'Super Admin')->where('guard_name', 'tenant'))
            ->first();
    }

    private function currentTenant(): Tenant
    {
        $tenant = tenancy()->tenant;

        if (! $tenant instanceof Tenant) {
            throw new RuntimeException('Tenant context is required to send tenant credentials.');
        }

        return $tenant;
    }

    private function tenantCompanyEmail(Tenant $tenant): string
    {
        $email = Str::lower(trim((string) $tenant->company_email));

        if (blank($email)) {
            throw new RuntimeException('Tenant company email is required.');
        }

        return $email;
    }

    private function tenantDomainUrl(Tenant $tenant): string
    {
        $domain = $tenant->primaryDomain()?->domain;

        if (blank($domain)) {
            throw new RuntimeException('Tenant domain is required before tenant emails can be sent.');
        }
        $appUrl = (string) config('app.url');
        $configuredScheme = parse_url($appUrl, PHP_URL_SCHEME);
        $scheme = ($configuredScheme ? $configuredScheme : (app()->environment('production') ? 'https' : 'http'));
        $port = parse_url($appUrl, PHP_URL_PORT);
        $authority = $domain;

        if ($port && ! str_contains($authority, ':')) {
            $authority .= ':' . $port;
        }

        return "{$scheme}://{$authority}";
    }

    private function tenantPrimaryColor(): string
    {
        return app(ThemeRegistry::class)->get(app(ThemeSettings::class)->theme_key)['primary'];
    }
}
