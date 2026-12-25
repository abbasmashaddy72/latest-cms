<?php

declare(strict_types=1);

namespace Modules\Security\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\Base\Contracts\ContextProvider;
use Modules\Base\Contracts\SensitiveOperationAudit;

class SensitiveAudit implements SensitiveOperationAudit
{
    public function before(string $operation, Model $subject, array $changes = []): string
    {
        $receipt = (string) Str::uuid();
        app(SecurityRecorder::class)->record($operation . '.attempt', [
            'changes' => $changes,
            'ip' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'session_correlation' => request()->hasSession() ? hash_hmac('sha256', request()->session()
                ->getId(), config('app.key')) : null,
        ], $receipt . ':attempt', $subject::class, (string) ($subject->getKey() ?? 'pending'));

        return $receipt;
    }

    public function completed(string $operation, Model $subject, string $receipt): void
    {
        $recorder = app(SecurityRecorder::class);
        $subjectType = $subject::class;
        $subjectKey = (string) ($subject->getKey() ?? 'pending');
        $context = app(ContextProvider::class)->current();
        $subject->getConnection()
            ->afterCommit(fn () => $recorder->record($operation . '.completed', ['origin' => $context->toArray()], $receipt . ':completed', $subjectType, $subjectKey, $context->tenantId, $context));
    }
}
