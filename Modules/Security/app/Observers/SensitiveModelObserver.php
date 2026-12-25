<?php

declare(strict_types=1);

namespace Modules\Security\Observers;

use Illuminate\Database\Eloquent\Model;
use Modules\Base\Contracts\SensitiveOperationAudit;
use WeakMap;

class SensitiveModelObserver
{
    private WeakMap $receipts;

    /** @param list<string> $fields */
    public function __construct(private string $operation, private array $fields = [], private bool $onDelete = false)
    {
        $this->receipts = new WeakMap;
    }

    public function updating(Model $record): void
    {
        if (! $this->onDelete && (! $this->fields || $record->isDirty($this->fields))) {
            $this->receipts[$record] = app(SensitiveOperationAudit::class)->before($this->operation, $record, $record->getDirty());
        }
    }

    public function deleting(Model $record): void
    {
        if ($this->onDelete) {
            $this->receipts[$record] = app(SensitiveOperationAudit::class)->before($this->operation, $record);
        }
    }

    public function completed(Model $record): void
    {
        if (isset($this->receipts[$record])) {
            app(SensitiveOperationAudit::class)->completed($this->operation, $record, $this->receipts[$record]);
            unset($this->receipts[$record]);
        }
    }
}
