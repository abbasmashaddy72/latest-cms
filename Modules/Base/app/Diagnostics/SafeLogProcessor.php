<?php

declare(strict_types=1);

namespace Modules\Base\Diagnostics;

use Illuminate\Support\Facades\Context;
use Monolog\LogRecord;
use Throwable;

/** Sanitize before handlers format exception objects, request data or bindings. */
final class SafeLogProcessor
{
    public function __invoke(LogRecord $record): LogRecord
    {
        $context = $record->context;
        $exception = $context['exception'] ?? null;
        $message = $record->message;

        if ($exception instanceof Throwable) {
            $context['exception'] = SafeExceptionDetails::summary($exception);
            $context['trace'] = SafeExceptionDetails::trace($exception);

            if ($exception->getPrevious() !== null) {
                $previous = SafeExceptionDetails::summary($exception->getPrevious());
                $context['previous_exception'] = [
                    'exception_class' => $previous['exception_class'],
                    'error_category' => $previous['error_category'],
                    'sqlstate' => $previous['sqlstate'] ?? null,
                ];
            }

            // Never persist Throwable::getMessage(), even when it contains
            // what appears to be a harmless framework error.
            $message = 'Unhandled application exception';
        } elseif (! self::isStructuredEvent($message)
            && ! in_array($message, [
                'Application log',
                'Unhandled application exception',
                'Module diagnostic',
                'Automation delivery failed.',
                'CMS publication alert could not enqueue.',
            ], true)) {
            $context['message_hash'] = hash_hmac('sha256', $message, (string) config('app.key'));
            $message = 'Application log';
        }

        $request = ! app()->runningInConsole() && app()->bound('request') ? request() : null;
        $requestId = Context::get('request_id') ?? $request?->attributes->get('request_id');
        $context += [
            'tenant_id' => $request?->attributes->get('diagnostics_tenant_id'),
            'event' => self::isStructuredEvent($message) ? $message : 'application.log',
            'correlation_id' => Context::get('correlation_id') ?? $requestId,
            'request_id' => $requestId,
            'job_id' => Context::get('job_id'),
        ];
        $redactor = new Redactor;

        return $record->with(
            message: mb_substr($message, 0, 512),
            context: $redactor->diagnostic($context),
            extra: $redactor->diagnostic($record->extra),
        );
    }

    private static function isStructuredEvent(string $message): bool
    {
        // Require a namespaced event name: a plain token or customer value
        // must not accidentally be treated as safe free-text log content.
        return (bool) preg_match('/^[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*){1,12}$/D', $message);
    }
}
