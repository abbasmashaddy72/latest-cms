<?php

declare(strict_types=1);

namespace Modules\Filament\Widgets;

use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Livewire\Attributes\Locked;
use Modules\Filament\Contracts\RequiresPageContext;
use Modules\Filament\Tables\ReportTableBuilder;

/** Displays the already-authorized results supplied by its owning report. */
class ReportTable extends TableWidget implements RequiresPageContext
{
    /** @var list<array{field: string, label?: string, align?: string, class?: string, summary?: string}> */
    #[Locked]
    public array $reportColumns = [];

    /** @var array<array-key, array<string, mixed>> */
    #[Locked]
    public array $reportRows = [];

    /** @var list<string> */
    #[Locked]
    public array $hiddenColumns = [];

    /** @var array<string, string|int|float> */
    #[Locked]
    public array $reportSummary = [];

    #[Locked]
    public string $emptyMessage = '';

    protected static bool $isLazy = false;

    protected static bool $isDiscovered = false;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return (new ReportTableBuilder($this->reportColumns, $this->reportRows, $this->hiddenColumns, $this->emptyMessage, $this->reportSummary))->configure($table);
    }
}
