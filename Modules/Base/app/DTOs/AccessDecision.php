<?php

declare(strict_types=1);

namespace Modules\Base\DTOs;

use InvalidArgumentException;

readonly class AccessDecision
{
    public function __construct(public string $module, public string $status, public string $reason)
    {
        if (! in_array($status, [
            'allowed',
            'denied',
            'unavailable',
        ], true) || $module === '' || $reason === '') {
            throw new InvalidArgumentException('Access decisions require an explicit status and reason.');
        }
    }

    public function allowed(): bool
    {
        return $this->status === 'allowed';
    }
}
