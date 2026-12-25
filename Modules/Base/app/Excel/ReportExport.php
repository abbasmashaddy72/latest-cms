<?php

declare(strict_types=1);

namespace Modules\Base\Excel;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Modules\Base\Traits\HasDateRangeParser;

/**
 * @template TEntity of Model
 */
abstract class ReportExport implements Export, WithMultipleSheets
{
    use HasDateRangeParser;

    /** @var TEntity */
    protected Model $entity;

    protected Carbon $startDate;

    protected Carbon $endDate;

    protected ?string $extraAttribute;

    /**
     * @param TEntity $entity
     */
    public function __construct(Model $entity, string|array $dateFilter, ?string $extraAttribute = null)
    {
        $this->entity = $entity;
        [$this->startDate, $this->endDate] = $this->parseDateRange($dateFilter);
        $this->extraAttribute = $extraAttribute;
    }

    /**
     * Required by WithMultipleSheets.
     */
    abstract public function sheets(): array;
}
