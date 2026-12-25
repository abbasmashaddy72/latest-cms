<?php

declare(strict_types=1);

namespace Modules\IAM\Diagnostics;

use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Event;
use Modules\Base\Diagnostics\Diagnostics;
use Modules\Base\Diagnostics\ModuleLog;
use Modules\Base\DTOs\ActorContext;
use Modules\Base\DTOs\ExecutionContext;

final class AuthenticationDiagnostics
{
    public static function register(): void
    {
        foreach ([
            Login::class => 'login',
            Logout::class => 'logout',
            Failed::class => 'failed',
            Lockout::class => 'lockout',
        ] as $class => $operation) {
            Event::listen($class, function ($event) use ($operation): void {
                $current = Diagnostics::context();
                $guard = $event->guard ?? null;
                $user = $event->user ?? null;
                $denied = in_array($operation, ['failed', 'lockout'], true);
                $actor = new ActorContext;

                if (! $denied && $user !== null && is_string($guard)
                    && (! method_exists($user, 'authorizationTenantId') || $user->authorizationTenantId() === $current->tenantId)) {
                    $actor = new ActorContext((string) $user->getAuthIdentifier(), $guard);
                }
                $context = new ExecutionContext(
                    tenantId: $current->tenantId,
                    actor: $actor,
                    requestId: $current->requestId,
                    jobId: $current->jobId,
                    correlationId: $current->correlationId,
                    release: $current->release
                );

                if (! app()->runningInConsole() && ! $denied) {
                    request()->attributes->set('diagnostics_actor', ['id' => $actor->id, 'guard' => $actor->guard]);
                }

                if ($denied) {
                    // Essential security metadata stays visible with optional diagnostics off.
                    ModuleLog::required('iam', 'security', 'authentication.' . $operation, 'notice', [
                        ...$context->toArray(),
                        'module' => 'iam',
                        'category' => 'authentication',
                        'event' => 'authentication.' . $operation,
                        'guard' => $guard,
                        'outcome' => 'denied',
                    ]);

                    return;
                }
                Diagnostics::record(
                    'iam',
                    'authentication',
                    'authentication.' . $operation,
                    fn (): array => ['guard' => $guard, 'result' => 'completed'],
                    'info',
                    $context
                );
            });
        }
    }
}
