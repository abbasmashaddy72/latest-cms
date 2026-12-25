<?php

declare(strict_types=1);

namespace Modules\Base\DTOs;

use InvalidArgumentException;

readonly class ExecutionContext
{
    public function __construct(public ?string $tenantId = null, public ActorContext $actor = new ActorContext, public ?string $requestId = null, public ?string $jobId = null, public ?string $correlationId = null, public string $release = 'unknown', public ?string $panel = null)
    {
        foreach ([
            $tenantId,
            $requestId,
            $jobId,
            $correlationId,
        ] as $identifier) {
            if ($identifier === '' || $identifier !== null && strlen($identifier) > 191) {
                throw new InvalidArgumentException('Context IDs must be null or bounded opaque identifiers.');
            }
        }
    }

    public function scope(): string
    {
        return $this->tenantId === null ? 'central' : 'tenant';
    }

    public function toArray(): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'actor_id' => $this->actor->id,
            'actor_guard' => $this->actor->guard,
            'request_id' => $this->requestId,
            'job_id' => $this->jobId,
            'correlation_id' => $this->correlationId,
            'release' => $this->release,
            'panel' => $this->panel,
        ];
    }
}
