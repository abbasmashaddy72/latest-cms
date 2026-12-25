<?php

declare(strict_types=1);

namespace Modules\Base\Contracts;

use Modules\Base\DTOs\AuditRecord;

interface AuditEmitter
{
    /** Queue after commit when a transaction is active; throw if mandatory persistence is unavailable. */
    public function emit(AuditRecord $record): void;
}
