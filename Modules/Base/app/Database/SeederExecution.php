<?php

declare(strict_types=1);

namespace Modules\Base\Database;

use Modules\Base\Contracts\ContextProvider;

class SeederExecution
{
    private array $stack = [];

    public function run(string $connection, callable $operation): mixed
    {
        $this->stack[] = [$connection, app(ContextProvider::class)->current()->tenantId];

        try {
            return $operation();
        } finally {
            array_pop($this->stack);
        }
    }

    public function activeFor(string $connection): bool
    {
        return $this->stack !== [] && end($this->stack) === [$connection, app(ContextProvider::class)->current()->tenantId];
    }
}
