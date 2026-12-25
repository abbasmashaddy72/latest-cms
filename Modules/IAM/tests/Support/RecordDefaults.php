<?php

declare(strict_types=1);

namespace Modules\IAM\Tests\Support;

use Modules\IAM\Models\BaseUser;
use RuntimeException;

/** Module-owned test-only record defaults, not production demo data. */
final class RecordDefaults
{
    public static function raw(string $class, array $attributes, array $context, array $person, array $credentials, string $key): array
    {
        $defaults = match (true) {
            is_a($class, BaseUser::class, true) => $credentials + [
                'name' => 'Test User ' . $key,
                'is_active' => true,
                'force_renew_password' => false,
            ],
            default => throw new RuntimeException('No test record seed definition for ' . $class),
        };

        return array_replace($defaults, $attributes);
    }
}
