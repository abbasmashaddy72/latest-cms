<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Unit;

use DateTimeImmutable;
use Error;
use Modules\Base\Diagnostics\Redactor;
use Modules\Base\Diagnostics\SafeExceptionDetails;
use Modules\Base\Diagnostics\SafeLogProcessor;
use Monolog\Level;
use Monolog\LogRecord;
use RuntimeException;
use Tests\TestCase;

class SafeLogProcessorTest extends TestCase
{
    public function test_sqlstate_and_trace_survive_without_query_bindings_or_customer_data(): void
    {
        config()->set('logging.sanitization.technical_details', false);
        $exception = new RuntimeException('SQLSTATE[42S22]: Unknown column customer_email, password=private-token');
        $record = new LogRecord(new DateTimeImmutable, 'app', Level::Error, 'Insert failed: private-token', [
            'exception' => $exception,
            'policy_number' => 'P-123',
            'customer_email' => 'secret@example.test',
            'amount' => 5400,
            'status_code' => 500,
        ], ['access_token' => 'private-token']);

        $sanitized = (new SafeLogProcessor)($record);
        $payload = json_encode([$sanitized->message, $sanitized->context, $sanitized->extra], JSON_THROW_ON_ERROR);

        self::assertSame('Unhandled application exception', $sanitized->message);
        self::assertSame('42S22', $sanitized->context['exception']['sqlstate']);
        self::assertSame('database.unknown_column', $sanitized->context['exception']['error_category']);
        self::assertSame(RuntimeException::class, $sanitized->context['exception']['exception_class']);
        self::assertSame(500, $sanitized->context['status_code']);
        self::assertArrayHasKey('trace', $sanitized->context);
        self::assertStringNotContainsString('private-token', $payload);
        self::assertStringNotContainsString('customer_email', $payload);
        self::assertStringNotContainsString('secret@example.test', $payload);
        self::assertStringNotContainsString('P-123', $payload);
        self::assertStringNotContainsString('5400', $payload);
    }

    public function test_local_debug_can_record_parsed_class_and_method_not_raw_message(): void
    {
        config()->set('logging.sanitization.technical_details', true);
        $exception = new Error('Call to undefined method Modules\\InCore\\Services\\PolicyService::calculate() password=secret123');
        $details = SafeExceptionDetails::summary($exception);

        if (app()->environment('local')) {
            self::assertSame('Modules\\InCore\\Services\\PolicyService::calculate', $details['technical_symbol']);
        } else {
            self::assertArrayNotHasKey('technical_symbol', $details);
        }
        self::assertSame('php.undefined_method', $details['error_category']);
        self::assertStringNotContainsString('secret123', json_encode($details, JSON_THROW_ON_ERROR));
    }

    public function test_non_local_environment_never_emits_technical_symbols_by_default(): void
    {
        config()->set('logging.sanitization.technical_details', false);
        $exception = new Error('Call to undefined method Example\\Service::run() password=secret123');
        self::assertArrayNotHasKey('technical_symbol', SafeExceptionDetails::summary($exception));
    }

    public function test_arbitrary_plain_log_messages_are_replaced_by_hash(): void
    {
        $record = new LogRecord(new DateTimeImmutable, 'app', Level::Error, 'Customer alice@example.test token=private', ['email' => 'alice@example.test']);
        $sanitized = (new SafeLogProcessor)($record);

        self::assertSame('Application log', $sanitized->message);
        self::assertSame('application.log', $sanitized->context['event']);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $sanitized->context['message_hash']);
        self::assertStringNotContainsString('alice@example.test', json_encode($sanitized->context, JSON_THROW_ON_ERROR));
    }

    public function test_file_paths_outside_source_trees_do_not_expose_private_names(): void
    {
        self::assertNull(SafeExceptionDetails::safeFile(base_path('storage/app/private/insurance-policy.pdf')));
        self::assertSame('Modules/InCore/app/Service.php', SafeExceptionDetails::safeFile(base_path('Modules/InCore/app/Service.php')));
        self::assertSame('QueryException.php', SafeExceptionDetails::safeFile('/elsewhere/vendor/file/QueryException.php'));
    }

    public function test_diagnostic_redactor_only_allows_valid_sqlstates_and_structured_codes(): void
    {
        $redacted = (new Redactor)->diagnostic([
            'sqlstate' => '42S22',
            'error_category' => 'database.unknown_column',
            'technical_symbol' => 'Modules\\Motor\\Policy::calculate',
            'premium' => 5400,
            'message' => 'private',
            'previous_exception' => ['exception_class' => RuntimeException::class, 'sqlstate' => 'not-a-code'],
        ]);

        self::assertSame('42S22', $redacted['sqlstate']);
        self::assertSame('database.unknown_column', $redacted['error_category']);
        self::assertArrayNotHasKey('premium', $redacted);
        self::assertArrayNotHasKey('message', $redacted);
        self::assertArrayNotHasKey('sqlstate', $redacted['previous_exception']);
    }
}
