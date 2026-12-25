<?php

declare(strict_types=1);

namespace Modules\Filament\Actions\Exports\Jobs;

use AnourValar\EloquentSerialize\Facades\EloquentSerializeFacade;
use Filament\Actions\Exports\Jobs\ExportCsv as BaseExportCsv;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use League\Csv\Writer;
use Modules\Base\Contracts\ModuleAccess;
use Modules\Base\Contracts\RefreshesModuleAccess;
use Modules\Base\Enums\QueueName;
use Modules\Base\Settings\SettingsContextResolver;
use Modules\Base\Settings\SettingsScope;
use Modules\Filament\Exports\ExportAuthorization;
use SplTempFileObject;
use Throwable;

class ExportCsv extends BaseExportCsv
{
    public ?string $exportContext = null;

    public function __construct(Export $export, string $query, array $records, int $page, array $columnMap, array $options = [])
    {
        parent::__construct($export, $query, $records, $page, $columnMap, $options);
        $this->onQueue(QueueName::Exports->onDefaultConnection());
        $this->exportContext = app(SettingsContextResolver::class)->resolve(SettingsScope::Both)->cacheKey('exports');
    }

    public function handle(): void
    {
        /** @var ModuleAccess $access */
        $access = app(ModuleAccess::class);

        if ($access instanceof RefreshesModuleAccess) {
            $access->refreshCurrentContext();
        }
        $context = app(SettingsContextResolver::class)->resolve(SettingsScope::Both);
        abort_unless($this->exportContext === $context->cacheKey('exports'), 403);

        $linkedUser = $this->export->getRelationValue('user');
        $user = $linkedUser instanceof Model ? $linkedUser->fresh() : null;
        abort_unless($user instanceof Authenticatable && (bool) $user->getAttribute('is_active'), 403);
        $model = $this->exporter::getModel();

        app(ExportAuthorization::class)->authorize($user, $model);
        $previousGuard = auth()->getDefaultDriver();
        $guard = $context->scope === 'tenant' ? 'tenant' : 'web';

        /** @var SessionGuard $sessionGuard */
        $sessionGuard = auth($guard);
        $previousUser = $sessionGuard->user();
        auth()->shouldUse($guard);
        $sessionGuard->setUser($user);

        try {
            $this->exportRows($user);
        } finally {
            $previousUser ? $sessionGuard->setUser($previousUser) : $sessionGuard->forgetUser();
            auth()->shouldUse($previousGuard);
        }
    }

    private function exportRows(Authenticatable $user): void
    {
        $processedRows = 0;
        $successfulRows = 0;
        $csv = Writer::createFromFileObject(new SplTempFileObject);
        $csv->setDelimiter($this->exporter::getCsvDelimiter());
        $query = EloquentSerializeFacade::unserialize($this->query);

        foreach ($this->exporter->getCachedColumns() as $column) {
            $column->applyRelationshipAggregates($query);
            $column->applyEagerLoading($query);
        }

        foreach ($query->find($this->records) as $record) {
            Gate::forUser($user)->authorize('view', $record);

            try {
                $csv->insertOne(($this->exporter)($record));
                $successfulRows++;
            } catch (Throwable $exception) {
                report($exception);
            }
            $processedRows++;
        }
        $filePath = $this->export->getFileDirectory() . DIRECTORY_SEPARATOR . str_pad(strval($this->page), 16, '0', STR_PAD_LEFT) . '.csv';
        $this->export->getFileDisk()->put($filePath, $csv->toString(), Filesystem::VISIBILITY_PRIVATE);
        $this->export::query()
            ->whereKey($this->export->getKey())
            ->update([
                'processed_rows' => DB::raw('processed_rows + ' . $processedRows),
                'successful_rows' => DB::raw('successful_rows + ' . $successfulRows),
            ]);
        $this->export::query()
            ->whereKey($this->export->getKey())
            ->whereColumn('processed_rows', '>', 'total_rows')
            ->update(['processed_rows' => DB::raw('total_rows')]);
        $this->export::query()
            ->whereKey($this->export->getKey())
            ->whereColumn('successful_rows', '>', 'total_rows')
            ->update(['successful_rows' => DB::raw('total_rows')]);
    }
}
