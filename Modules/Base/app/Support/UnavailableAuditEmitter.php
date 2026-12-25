<?php

declare(strict_types=1);

namespace Modules\Base\Support;

use Modules\Base\Contracts\AuditEmitter;
use Modules\Base\DTOs\AuditRecord;
use RuntimeException;

class UnavailableAuditEmitter implements AuditEmitter
{
    public function emit(AuditRecord $record): void
    {
        throw new RuntimeException('Mandatory audit adapter is unavailable.');
    }
}
