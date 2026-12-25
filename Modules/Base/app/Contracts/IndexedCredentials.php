<?php

declare(strict_types=1);

namespace Modules\Base\Contracts;

interface IndexedCredentials
{
    /** @return array{0: string, 1: ?string}|null */
    public function credentialIndex(string $attribute, mixed $value): ?array;
}
