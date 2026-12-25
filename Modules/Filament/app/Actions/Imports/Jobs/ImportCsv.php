<?php

declare(strict_types=1);

namespace Modules\Filament\Actions\Imports\Jobs;

use Filament\Actions\Imports\Events\ImportChunkProcessed;
use Filament\Actions\Imports\Exceptions\RowImportFailedException;
use Filament\Actions\Imports\Jobs\ImportCsv as BaseImportCsv;
use Filament\Actions\Imports\Models\Import;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Modules\Base\Contracts\ModuleAccess;
use Modules\Base\Contracts\RefreshesModuleAccess;
use Modules\Base\Diagnostics\Diagnostics;
use Modules\Base\Enums\QueueName;
use Modules\Base\Settings\SettingsContextResolver;
use Modules\Base\Settings\SettingsScope;
use Modules\Filament\Actions\Imports\ImportAuthorization;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

class ImportCsv extends BaseImportCsv
{
    public ?string $importContext = null;

    public function __construct(Import $import, array|string $rows, array $columnMap, array $options = [])
    {
        parent::__construct($import, $rows, $columnMap, $options);
        $this->onQueue(QueueName::Imports->onDefaultConnection());
        $this->importContext = app(SettingsContextResolver::class)->resolve(SettingsScope::Both)->cacheKey('imports');
    }

    public function handle(): void
    {
        /** @var ModuleAccess $access */
        $access = app(ModuleAccess::class);

        if ($access instanceof RefreshesModuleAccess) {
            $access->refreshCurrentContext();
        }
        $context = app(SettingsContextResolver::class)->resolve(SettingsScope::Both);
        abort_unless($this->importContext === $context->cacheKey('imports'), 403);

        $linkedUser = $this->import->getRelationValue('user');
        $user = $linkedUser instanceof Model ? $linkedUser->fresh() : null;
        abort_unless($user instanceof Authenticatable && (bool) $user->getAttribute('is_active'), 403);
        app(ImportAuthorization::class)->authorize($user, $this->importer::getModel());
        $guard = $context->scope === 'tenant' ? 'tenant' : 'web';
        $previousGuard = auth()->getDefaultDriver();

        /** @var SessionGuard $sessionGuard */
        $sessionGuard = auth($guard);
        $previousUser = $sessionGuard->user();
        auth()->shouldUse($guard);
        $sessionGuard->setUser($user);

        try {
            $this->importer = $this->import->getImporter($this->columnMap, $this->options);
            $connection = app($this->importer::getModel())->getConnection();
            abort_unless($connection->getName() === $this->import->getConnection()->getName(), 403);
            $connection->transaction(fn () => $this->importRows());
        } finally {
            $previousUser ? $sessionGuard->setUser($previousUser) : $sessionGuard->forgetUser();
            auth()->shouldUse($previousGuard);
        }
    }

    private function importRows(): void
    {
        $processedRows = 0;
        $successfulRows = 0;

        if (! is_array($this->rows)) {
            $rows = unserialize(base64_decode($this->rows, true), ['allowed_classes' => false]);
        }

        if (! is_array($rows ?? $this->rows)) {
            throw new InvalidArgumentException('Import rows must be an array.');
        }

        foreach ($rows ?? $this->rows as $row) {
            $row = $this->utf8Encode($row);

            try {
                $this->import->getConnection()
                    ->transaction(fn () => ($this->importer)($row));
                $successfulRows++;
            } catch (AuthorizationException|HttpException $exception) {
                throw $exception;
            } catch (RowImportFailedException $exception) {
                $this->logFailedRow($row, $exception
                    ->getMessage());
            } catch (ValidationException $exception) {
                $this->logFailedRow($row, collect($exception
                    ->errors())
                    ->flatten()
                    ->implode(' '));
            } catch (Throwable $exception) {
                report($exception);
                $this->logFailedRow($row);
            }
            $processedRows++;
        }
        $this->import::query()
            ->whereKey($this->import)
            ->update([
                'processed_rows' => DB::raw('processed_rows + ' . $processedRows),
                'successful_rows' => DB::raw('successful_rows + ' . $successfulRows),
            ]);
        $this->import::query()
            ->whereKey($this->import)
            ->whereColumn('processed_rows', '>', 'total_rows')
            ->update(['processed_rows' => DB::raw('total_rows')]);
        $this->import::query()
            ->whereKey($this->import)
            ->whereColumn('successful_rows', '>', 'total_rows')
            ->update(['successful_rows' => DB::raw('total_rows')]);
        $this->import->refresh();
        $this->import->failedRows()->createMany($this->failedRows);
        event(new ImportChunkProcessed($this->import, $this->columnMap, $this->options, $processedRows, $successfulRows));
        Diagnostics::record('filament', 'imports', 'import.chunk_processed', fn (): array => [
            'rows' => $processedRows,
            'count' => $successfulRows,
            'result' => $processedRows === $successfulRows ? 'completed' : 'partial',
        ], 'debug');
    }
}
