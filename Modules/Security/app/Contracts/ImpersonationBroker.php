<?php

declare(strict_types=1);

namespace Modules\Security\Contracts;

interface ImpersonationBroker
{
    public function authorized(string $actorId, string $tenantId, string $subjectId, string $redirect): bool;

    public function consume(string $tenantId, string $subjectId): void;
}
