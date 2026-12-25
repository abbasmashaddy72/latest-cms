<?php

declare(strict_types=1);

namespace Modules\Filament\Tables;

use Brick\Math\BigDecimal;
use Carbon\Carbon;
use Carbon\Exceptions\InvalidFormatException;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\PaginationMode;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\Base\Support\LocalizedDateTimeFormats;
use PhpOffice\PhpSpreadsheet\Shared\Date as SpreadsheetDate;

final readonly class ReportTableBuilder
{
    public function __construct(private array $reportColumns, private array $reportRows, private array $hiddenColumns = [], private string $emptyMessage = '', private array $reportSummary = []) {}

    public function configure(Table $table): Table
    {
        return $table->heading(null)
            ->paginationMode(PaginationMode::Default)
            ->records(function (?string $search, ?string $sortColumn, ?string $sortDirection, int $page, int $recordsPerPage): LengthAwarePaginator {
                $rows = $this->filteredRows($search);
                $fields = array_column($this->reportColumns, 'field');

                if ($sortColumn !== null && in_array($sortColumn, $fields, true)) {
                    $rows = $rows->sort(function (array $first, array $second) use ($sortColumn, $sortDirection): int {
                        $left = (string) data_get($first, $sortColumn, '');
                        $right = (string) data_get($second, $sortColumn, '');
                        $leftNumber = $this->numericSortValue($left);
                        $rightNumber = $this->numericSortValue($right);
                        $order = $leftNumber !== null && $rightNumber !== null
                            ? BigDecimal::of($leftNumber)->compareTo(BigDecimal::of($rightNumber))
                            : strnatcasecmp($left, $right);

                        if (($leftNumber === null || $rightNumber === null) && filled($left) && filled($right) && $this->isDateField($sortColumn)) {
                            try {
                                $order = Carbon::parse($left)->getTimestamp() <=> Carbon::parse($right)->getTimestamp();
                            } catch (InvalidFormatException) {
                                $order = strnatcasecmp($left, $right);
                            }
                        }

                        return $sortDirection === 'desc' ? -$order : $order;
                    });
                }

                return new LengthAwarePaginator($rows->forPage($page, $recordsPerPage), $rows->count(), $recordsPerPage, $page);
            })
            ->columns(array_map(function (array $definition): TextColumn {
                $column = TextColumn::make($definition['field'])
                    ->label($definition['label'] ?? $definition['field'])
                    ->formatStateUsing(fn (mixed $state): mixed => $this->displayValue($state, $definition['field']))
                    ->searchable()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: in_array($definition['field'], $this->hiddenColumns, true));

                if (($definition['align'] ?? '') === 'text-right') {
                    $column->alignEnd();
                }

                return $column->extraCellAttributes(['class' => $definition['class'] ?? '']);
            }, $this->reportColumns))
            ->recordClasses(fn (array $record): ?string => $record['_row_class'] ?? null)
            ->searchable()
            ->paginationPageOptions([10, 25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->emptyStateHeading($this->emptyMessage ?: __('filament-tables::table.empty.heading'))
            ->contentFooter(fn ($livewire) => view('filament-infrastructure::components.report.native-summary', [
                'reportDefinitions' => $this->reportColumns,
                'reportSummary' => $this->reportSummary,
                'reportDataRows' => $this->filteredRows($livewire->getTableSearch()),
            ]));
    }

    private function isDateField(string $field): bool
    {
        return preg_match('/(^|_)date(_|$)/', $field) === 1 || str_ends_with($field, '_at');
    }

    private function displayValue(mixed $value, string $field): mixed
    {
        if ($this->isDateField($field) && is_numeric($value) && (float) $value > 0 && (float) $value <= 2958465) {
            return Carbon::instance(SpreadsheetDate::excelToDateTimeObject((float) $value))->format(LocalizedDateTimeFormats::date());
        }

        return $value;
    }

    private function numericSortValue(string $value): ?string
    {
        return preg_match('/^[\p{Sc}\s]*([+\-]?\d[\d,]*(?:\.\d+)?)(?:\s*\([^)]*\))?$/u', trim($value), $matches)
            ? str_replace(',', '', $matches[1])
            : null;
    }

    /** @return Collection<array-key, array<string, mixed>> */
    private function filteredRows(?string $search): Collection
    {
        $rows = collect($this->reportRows);

        if (blank($search)) {
            return $rows;
        }

        $fields = array_column($this->reportColumns, 'field');
        $search = mb_strtolower($search);

        return $rows->filter(fn (array $row): bool => collect($fields)->contains(
            fn (string $field): bool => str_contains(mb_strtolower((string) data_get($row, $field, '')), $search),
        ));
    }
}
