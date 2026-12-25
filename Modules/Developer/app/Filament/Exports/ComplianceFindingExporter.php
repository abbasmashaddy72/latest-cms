<?php

declare(strict_types=1);

namespace Modules\Developer\Filament\Exports;

use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Database\Eloquent\Model;
use Modules\Developer\Models\ComplianceFinding;
use Modules\Developer\Services\DeveloperAccess;
use Modules\Filament\Exports\BaseExporter;

/** Native, queued Filament export. Data remains on the Central connection. */
class ComplianceFindingExporter extends BaseExporter
{
    protected static ?string $model = ComplianceFinding::class;

    public function __invoke(Model $record): array
    {
        // The existing Filament CSV worker also checks Gate::view per row.
        // This additional check protects the XLSX path and revoked permissions.
        app(DeveloperAccess::class)->authorize('view_architecture_compliance');

        return parent::__invoke($record);
    }

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('id')->label('ID'),
            ExportColumn::make('severity')->label(__('developer::labels.severity')),
            ExportColumn::make('rule_id')->label(__('developer::labels.rule')),
            ExportColumn::make('category')->label(__('developer::labels.category')),
            ExportColumn::make('module')->label(__('developer::labels.module')),
            ExportColumn::make('file')
                ->label(__('developer::labels.file'))
                ->formatStateUsing(fn (mixed $state): string => self::safeCell($state)),
            ExportColumn::make('reason')
                ->label(__('developer::labels.reason'))
                ->formatStateUsing(fn (mixed $state): string => self::safeCell($state)),
            ExportColumn::make('status')->label(__('developer::labels.status')),
            ExportColumn::make('owner')
                ->label(__('developer::labels.owner'))
                ->formatStateUsing(fn (mixed $state): string => self::safeCell($state)),
            ExportColumn::make('source_hash')->label(__('developer::labels.source_hash')),
            ExportColumn::make('first_seen_at')->label(__('developer::labels.first_seen_at')),
            ExportColumn::make('last_seen_at')->label(__('developer::labels.last_seen_at')),
            ExportColumn::make('exception_reason')
                ->label(__('developer::labels.exception_reason'))
                ->formatStateUsing(fn (mixed $state): string => self::safeCell($state)),
            ExportColumn::make('exception_expires_at')->label(__('developer::labels.exception_expires_at')),
        ];
    }

    /** Escapes leading formula characters for CSV and spreadsheet exports. */
    public static function safeCell(mixed $value): string
    {
        $text = (string) ($value ?? '');

        return preg_match('/^[\x00-\x20]*[=+@-]/', $text) === 1 ? "'" . $text : $text;
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        $body = number_format($export->successful_rows) . ' compliance findings exported.';
        $failed = $export->getFailedRowsCount();

        return $failed > 0 ? $body . ' ' . number_format($failed) . ' rows failed.' : $body;
    }
}
