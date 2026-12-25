<?php

declare(strict_types=1);

namespace Modules\Security\Services;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Base\Contracts\ContextProvider;
use Modules\Base\Diagnostics\Diagnostics;
use Modules\Base\DTOs\ActorContext;
use Modules\Base\DTOs\ExecutionContext;
use Modules\Security\Contracts\ImpersonationBroker;
use Modules\Security\Contracts\ImpersonationGateway;
use Modules\Security\Diagnostics\AccessDenialLogger;
use Modules\Security\Models\ImpersonationSession;

class ImpersonationService implements ImpersonationGateway
{
    public function issue(string $tenantId, string $subjectId, string $redirect, string $reason): string
    {
        $context = app(ContextProvider::class)->current();
        $reason = trim(strip_tags($reason));

        if (strlen($reason) < 10 || strlen($reason) > 500) {
            throw ValidationException::withMessages(['reason' => 'A support reason of 10–500 characters is required.']);
        }
        abort_unless($context->tenantId === null && $context->actor->guard === 'web' && $context->actor->id && app(ImpersonationBroker::class)->authorized($context->actor->id, $tenantId, $subjectId, $redirect), 403);
        $raw = Str::random(64);
        $session = ImpersonationSession::create([
            'id' => (string) Str::uuid(),
            'actor_key' => $context->actor->id,
            'subject_key' => $subjectId,
            'tenant_key' => $tenantId,
            'token_hash' => hash('sha256', $raw),
            'redirect_url' => $redirect,
            'reason' => $reason,
            'expires_at' => now()->addSeconds(60),
            'expires_epoch' => now()->timestamp + 60,
        ]);
        $this->audit('issued', $session);
        Diagnostics::record('tenant', 'impersonation', 'impersonation.issued', fn (): array => ['result' => 'issued']);

        return $raw;
    }

    public function redeem(string $raw, Request $request): RedirectResponse
    {
        if (config('security.enabled') !== true || strlen($raw) !== 64 || ! $request->hasSession()) {
            AccessDenialLogger::reason($request, 'impersonation_invalid_request');
            abort(403);
        }
        $connection = (new ImpersonationSession)->getConnection();

        return $connection->transaction(function () use ($raw, $request): RedirectResponse {
            $session = ImpersonationSession::where('token_hash', hash('sha256', $raw))->lockForUpdate()->first();

            if ($session === null) {
                AccessDenialLogger::reason($request, 'impersonation_token_not_found');
                abort(403);
            }

            if ($session->tenant_key !== app(ContextProvider::class)->current()->tenantId) {
                AccessDenialLogger::reason($request, 'impersonation_tenant_mismatch');
                abort(403);
            }

            if ($session->started_at || $session->ended_at) {
                AccessDenialLogger::reason($request, 'impersonation_token_already_used');
                abort(403);
            }

            if ((int) $session->expires_epoch <= now()->timestamp) {
                AccessDenialLogger::reason($request, 'impersonation_token_expired');
                abort(403);
            }

            if (! app(ImpersonationBroker::class)->authorized($session->actor_key, $session->tenant_key, $session->subject_key, $session->redirect_url)) {
                AccessDenialLogger::reason($request, 'impersonation_authorization_changed');
                abort(403);
            }
            $this->audit('started', $session);
            app(ImpersonationBroker::class)->consume($session->tenant_key, $session->subject_key);
            Diagnostics::record('tenant', 'impersonation', 'impersonation.started', fn (): array => ['result' => 'started']);
            $session->update([
                'started_at' => now(),
                'active_until_epoch' => now()->timestamp + 900,
            ]);
            $request->session()->regenerate();
            $request->session()->put('security.impersonation', $session->id);

            return new RedirectResponse($session->redirect_url);
        });
    }

    public function active(Request $request): bool
    {
        return app(ActiveImpersonation::class)->current($request) !== null;
    }

    public function end(Request $request, string $outcome = 'ended'): void
    {
        $id = $request->hasSession() ? $request->session()->get('security.impersonation') : null;

        if (! $id) {
            return;
        }
        $session = ImpersonationSession::findOrFail($id);
        abort_unless($session->tenant_key === app(ContextProvider::class)->current()->tenantId, 403);

        if (! $session->ended_at) {
            $this->audit($outcome, $session);
            Diagnostics::record('tenant', 'impersonation', 'impersonation.ended', fn (): array => ['result' => 'ended']);
            $session->update(['ended_at' => now()]);
        }
        $request->session()->forget('security.impersonation');
    }

    private function audit(string $stage, ImpersonationSession $session): void
    {
        $request = request();
        $origin = new ExecutionContext($session->tenant_key, new ActorContext($session->actor_key, 'web'), correlationId: $session->id);
        app(SecurityRecorder::class)->record('impersonation.' . $stage, [
            'reason' => $session->reason,
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'session_correlation' => $request->hasSession() ? hash_hmac('sha256', $request->session()
                ->getId(), config('app.key')) : null,
        ], $session->id . ':' . $stage, 'iam.user', $session->subject_key, $session->tenant_key, $origin);
    }
}
