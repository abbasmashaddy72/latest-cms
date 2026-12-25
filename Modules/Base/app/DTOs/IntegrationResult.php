<?php

declare(strict_types=1);

namespace Modules\Base\DTOs;

use InvalidArgumentException;

readonly class IntegrationResult
{
    public function __construct(public string $status, public ?string $reference = null, public array $data = [], public ?string $errorCode = null)
    {
        self::assertStatus($status);
        self::assertErrorCode($status, $errorCode);
    }

    private static function assertStatus(string $status): void
    {
        if (! in_array($status, ['succeeded', 'pending', 'failed', 'unavailable'], true)) {
            throw new InvalidArgumentException('Unknown integration outcome.');
        }
    }

    private static function assertErrorCode(string $status, ?string $errorCode): void
    {
        if (in_array($status, ['failed', 'unavailable'], true) && ($errorCode === null || $errorCode === '')) {
            throw new InvalidArgumentException('Failure outcomes require a safe machine-readable error code.');
        }

        if ($errorCode !== null && ! preg_match('/^[a-z][a-z0-9_.-]{0,63}$/D', $errorCode)) {
            throw new InvalidArgumentException('Integration error codes must be bounded machine-readable identifiers.');
        }
    }
}
