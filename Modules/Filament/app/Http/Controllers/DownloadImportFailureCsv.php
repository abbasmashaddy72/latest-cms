<?php

declare(strict_types=1);

namespace Modules\Filament\Http\Controllers;

use Filament\Actions\Imports\Importer;
use Filament\Actions\Imports\Models\FailedImportRow;
use Filament\Actions\Imports\Models\Import;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use League\Csv\ByteSequence;
use League\Csv\Writer;
use Modules\Base\Contracts\ModuleAccess;
use Modules\Base\Contracts\RefreshesModuleAccess;
use Modules\Base\Settings\SettingsContextResolver;
use Modules\Base\Settings\SettingsScope;
use Modules\Filament\Actions\Imports\ImportAuthorization;
use SplTempFileObject;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DownloadImportFailureCsv
{
    public function __invoke(Import $import): StreamedResponse
    {
        /** @var ModuleAccess $access */
        $access = app(ModuleAccess::class);

        if ($access instanceof RefreshesModuleAccess) {
            $access->refreshCurrentContext();
        }
        $context = app(SettingsContextResolver::class)->resolve(SettingsScope::Both);
        $authGuard = $context->scope === 'tenant' ? 'tenant' : 'web';
        $actor = auth($authGuard)->user();
        $actor = $actor instanceof Model ? $actor->fresh() : null;
        abort_unless($actor?->is_active, 403);
        // A permissive view policy must never authorize another user's private download.
        abort_unless($import->user?->is($actor), 403);

        if (filled(Gate::getPolicyFor($import::class))) {
            Gate::forUser($actor)->authorize('view', $import);
        } else {
            abort_unless($import->user()->is($actor), 403);
        }
        abort_unless(is_subclass_of($import->importer, Importer::class), 403);
        app(ImportAuthorization::class)->authorize($actor, $import->importer::getModel());
        $csv = Writer::createFromFileObject(new SplTempFileObject);
        $csv->setOutputBOM(ByteSequence::BOM_UTF8);

        /** @var FailedImportRow|null $firstRow */
        $firstRow = $import->failedRows()->first();
        abort_unless($firstRow !== null, 404);
        $columnHeaders = array_keys($firstRow->data);
        $columnHeaders[] = __('filament-actions::import.failure_csv.error_header');
        $csv->insertOne($columnHeaders);
        $import->failedRows()
            ->lazyById(100)
            ->each(fn (FailedImportRow $failedImportRow) => $csv->insertOne([
                ...$failedImportRow->data,
                'error' => $failedImportRow->validation_error ?? __('filament-actions::import.failure_csv.system_error'),
            ]));

        return response()->streamDownload(function () use ($csv) {
            foreach ($csv->chunk(1000) as $offset => $chunk) {
                echo $chunk;

                if ($offset % 1000) {
                    flush();
                }
            }
        }, __('filament-actions::import.failure_csv.file_name', [
            'import_id' => $import->getKey(),
            'csv_name' => (string) str($import->file_name)->beforeLast('.')->remove('.'),
        ]) . '.csv', [
            'Content-Type' => 'text/csv',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
