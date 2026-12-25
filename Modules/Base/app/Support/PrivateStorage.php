<?php

declare(strict_types=1);

namespace Modules\Base\Support;

use RuntimeException;

final class PrivateStorage
{
    public static function disk(): string
    {
        $name = config('filesystems.default');

        if (! self::allows($name)) {
            throw new RuntimeException('A private default filesystem disk is required.');
        }

        return $name;
    }

    public static function allows(mixed $name): bool
    {
        if (! is_string($name) || $name === '' || $name === 'public') {
            return false;
        }

        $configuration = config('filesystems.disks.' . $name);

        return is_array($configuration) && ($configuration['visibility'] ?? 'private') !== 'public';
    }
}
