<?php

declare(strict_types=1);

namespace Modules\Security\Services;

use Illuminate\Support\Str;
use LogicException;
use Modules\Base\Contracts\ContextProvider;
use Modules\Base\Contracts\ModuleAccess;
use Modules\Base\Diagnostics\Redactor;
use Modules\Base\DTOs\ExecutionContext;
use Modules\Security\Contracts\SecurityNotifier;
use Modules\Security\Models\SecurityEvent;

class SecurityRecorder
{
    public function record(string $type, array $properties = [], ?string $receipt = null, ?string $subjectType = null, ?string $subjectKey = null, ?string $tenantKey = null, ?ExecutionContext $origin = null): SecurityEvent
    {
        if (config('security.enabled') !== true || ! app(ModuleAccess::class)->decide('security', app(ContextProvider::class)->current())->allowed() || ! preg_match('/^[a-z][a-z0-9_.-]{0,79}$/D', $type)) {
            throw new LogicException('Security recording is unavailable or malformed.');
        }
        $context = $origin ?? app(ContextProvider::class)->current();
        $event = SecurityEvent::firstOrCreate(['receipt_key' => $receipt ?? (string) Str::uuid()], [
            'event_type' => $type,
            'severity' => app(SecurityClassifier::class)->severity($type),
            'tenant_key' => $tenantKey ?? $context->tenantId,
            'actor_key' => $context->actor->id,
            'subject_type' => $subjectType,
            'subject_key' => $subjectKey,
            'properties' => app(Redactor::class)->redact([
                ...$context->toArray(),
                ...$properties,
            ]),
        ]);

        if ($event->wasRecentlyCreated && ($event->severity === 'critical' || $event->event_type === 'security.digest')) {
            $event->getConnection()
                ->afterCommit(fn () => app(SecurityNotifier::class)->deliver($event));
        }

        return $event;
    }
}
