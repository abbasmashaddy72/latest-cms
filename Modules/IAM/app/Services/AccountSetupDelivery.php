<?php

declare(strict_types=1);

namespace Modules\IAM\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Support\Str;
use Modules\Base\Contracts\SensitiveOperationAudit;
use Modules\Base\Diagnostics\Diagnostics;
use Modules\Filament\Support\PanelIds;
use Modules\IAM\Authorization\ActorBoundary;
use Modules\IAM\Jobs\DeliverAccountSetup;
use Modules\IAM\Models\AccountSetupIntent;
use Modules\IAM\Models\BaseUser;
use Modules\IAM\Models\TenantUser;
use Modules\IAM\Plugins\IAMPlugin;
use Modules\InCore\Models\Customer;
use Modules\InCore\Models\SubAgent;
use Modules\Tenant\Services\ModuleManager;
use Modules\Tenant\Services\TenantContext;
use Throwable;

class AccountSetupDelivery
{
    public function request(Authenticatable&CanResetPassword $user, string $panelId, string $broker): AccountSetupIntent
    {
        abort_unless(tenancy()->initialized && tenant()?->is_active, 403);
        $user = $this->account($user::class, (string) $user->getAuthIdentifier(), $panelId, $broker, false);
        $intent = AccountSetupIntent::create([
            'account_type' => $user::class,
            'account_id' => $user->getAuthIdentifier(),
            'panel_id' => $panelId,
            'broker' => $broker,
            'credential_hash' => $this->credentialHash($user),
            'deadline_at' => now()->addDay(),
            'history' => [],
        ]);
        $intent->getConnection()->afterCommit(function () use ($intent): void {
            try {
                DeliverAccountSetup::dispatch((string) $intent->id);
            } catch (Throwable $diagnosticException) {
                Diagnostics::caught('iam', 'services.mail', 'account.setup_delivery_failed', $diagnosticException);
            }
        });

        return $intent;
    }

    public function relay(string $id): void
    {
        $tenant = app(TenantContext::class)->current();
        abort_unless($tenant?->is_active, 403);

        $candidate = AccountSetupIntent::whereKey($id)->firstOrFail();

        if (
            in_array($candidate->panel_id, ['customer', 'sub-agent'], true)
            && ! app(ModuleManager::class)->isAvailable('portal')
        ) {
            return;
        }
        $intent = (new AccountSetupIntent)
            ->getConnection()
            ->transaction(function () use ($id, $tenant): ?AccountSetupIntent {
                $item = AccountSetupIntent::whereKey($id)->lockForUpdate()->firstOrFail();

                if ($item->status === 'transmitting' && ! $item->claimed_until?->isFuture()) {
                    $this->state($item, 'review', 'transmission_lease_expired');

                    return null;
                }

                if ($item->status !== 'pending') {
                    return null;
                }

                if ($item->deadline_at->isPast()) {
                    $this->state($item, 'review', 'deadline_expired');

                    return null;
                }
                if ($tenant->primaryDomain() === null) {
                    return null;
                }

                $item->claim_token = (string) Str::uuid();
                $item->claimed_until = now()->addMinutes(2);
                $this->state($item, 'transmitting', 'claimed');

                return $item;
            }, 3);

        if (! $intent) {
            return;
        }

        try {
            $user = $this->account($intent->account_type, (string) $intent->account_id, $intent->panel_id, $intent->broker);
            abort_unless(hash_equals($intent->credential_hash, $this->credentialHash($user)), 403);
        } catch (Throwable $diagnosticException) {
            Diagnostics::caught('iam', 'services.mail', 'account.setup_authority_rejected', $diagnosticException);
            $this->finish($intent, 'review', 'account_authority_changed');

            return;
        }

        try {
            app(TenantAccessMailService::class)->deliverInvitation($user, $intent->panel_id, $intent->broker);
            $this->finish($intent, 'accepted', 'provider_accepted');
        } catch (Throwable $diagnosticException) {
            Diagnostics::caught('iam', 'services.mail', 'account.setup_transport_uncertain', $diagnosticException);
            $this->finish($intent, 'review', 'transport_outcome_uncertain');
        }
    }

    public function resend(string $id, string $reason, Authenticatable $actor): AccountSetupIntent
    {
        validator(compact('reason'), ['reason' => 'required|string|min:15|max:2000'])->validate();

        return (new AccountSetupIntent)
            ->getConnection()
            ->transaction(function () use ($id, $reason, $actor): AccountSetupIntent {
                $actor = $actor->fresh();
                abort_unless($actor && app(ActorBoundary::class)->allows($actor) && $actor->can('retry_account_setup'), 403);
                $item = AccountSetupIntent::whereKey($id)->lockForUpdate()->firstOrFail();
                abort_unless(in_array($item->status, ['review', 'transmitting'], true) && ! $item->claimed_until?->isFuture(), 409);
                $user = $this->account($item->account_type, (string) $item->account_id, $item->panel_id, $item->broker);
                $audit = app(SensitiveOperationAudit::class);
                $receipt = $audit->before('iam.account_setup_resend', $item, ['reason' => $reason, 'duplicate_delivery_possible' => true]);
                $this->state($item, 'superseded', 'authorized_resend');
                $next = $this->request($user, $item->panel_id, $item->broker);
                $audit->completed('iam.account_setup_resend', $item, $receipt);

                return $next;
            }, 3);
    }

    /**
     * @return BaseUser|Customer|SubAgent
     */
    private function account(string $class, string $id, string $panelId, string $broker, bool $requirePanelAccess = true): Authenticatable&CanResetPassword
    {
        // Accept historical, still-pending tenant setup intents without restoring
        // the obsolete /admin panel. Other panel IDs remain strict.
        $resolvedPanelId = $panelId === 'tenant' && $class === TenantUser::class && $broker === 'tenant_users'
            ? PanelIds::TENANT : $panelId;
        $panel = IAMPlugin::getPanel($resolvedPanelId);
        $provider = config('auth.passwords.' . $broker . '.provider');
        abort_unless($panel->getAuthPasswordBroker() === $broker && config('auth.providers.' . $provider . '.model') === $class, 403);
        $user = $class::whereKey($id)->where('is_active', true)->firstOrFail();
        $capturedTenant = $user instanceof BaseUser ? $user->authorizationTenantId() : (method_exists($user, 'authorizationContextId') ? $user->authorizationContextId() : null);
        abort_unless($capturedTenant === (string) tenant('id') && filled($user->email)
            && (! $requirePanelAccess || $user->canAccessPanel($panel)), 403);

        return $user;
    }

    /**
     * @param BaseUser|Customer|SubAgent $user
     */
    private function credentialHash(Authenticatable $user): string
    {
        abort_unless(filled(config('app.key')), 503);

        return hash_hmac('sha256', json_encode([
            $user::class,
            $user->getAuthIdentifier(),
            $user->getAuthPassword(),
            $user->email,
            $user->getAttributes()['external_session_version'] ?? null,
        ], JSON_THROW_ON_ERROR), (string) config('app.key'));
    }

    private function finish(AccountSetupIntent $intent, string $status, string $outcome): void
    {
        $intent->getConnection()->transaction(function () use ($intent, $status, $outcome): void {
            $item = AccountSetupIntent::whereKey($intent->id)->lockForUpdate()->firstOrFail();

            if ($item->claim_token !== $intent->claim_token) {
                return;
            }
            $this->state($item, $status, $outcome);
        }, 3);
    }

    private function state(AccountSetupIntent $item, string $status, string $outcome): void
    {
        $history = $item->history;
        abort_unless(count($history) < 20, 409);
        $history[] = ['outcome' => $outcome, 'at' => now()->toIso8601String()];
        $item->status = $status;
        $item->failure_code = in_array($status, ['pending', 'accepted', 'transmitting'], true) ? null : $outcome;

        if ($status !== 'transmitting') {
            $item->claim_token = null;
            $item->claimed_until = null;
        }
        $item->history = $history;
        $item->save();
    }
}
