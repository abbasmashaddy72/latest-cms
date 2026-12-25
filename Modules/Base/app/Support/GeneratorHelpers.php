<?php

declare(strict_types=1);

namespace Modules\Base\Support;

use Carbon\Carbon;
use Exception;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Modules\Base\Diagnostics\Diagnostics;

class GeneratorHelpers
{
    /**
     * Generate a unique number using an atomic cache counter.
     */
    public static function generateUniqueNumber($model, string $prefix, string $columnName, $customDate = null, string $dateFormat = 'Y/m'): string
    {
        $date = $customDate ? Carbon::parse($customDate) : Carbon::now();
        $formattedDate = $date->format($dateFormat);
        $databaseKey = hash('sha256', (new $model)->getConnection()->getDatabaseName());
        $modelKey = $databaseKey . ':' . str_replace('\\', ':', (string) $model);
        $counterKey = "unique_number:counter:{$modelKey}:{$columnName}:{$prefix}:{$formattedDate}";
        $lockKey = "unique_number:seed:{$modelKey}:{$columnName}:{$prefix}:{$formattedDate}";
        $cache = Cache::store();

        try {
            /** @var LockProvider $lockStore */
            $lockStore = $cache->getStore();
            $lockStore->lock($lockKey, 10)
                ->block(5, function () use ($cache, $counterKey, $model, $columnName, $formattedDate, $prefix): void {
                    if ($cache->has($counterKey)) {
                        return;
                    }
                    $lastRecord = ModelHelpers::getLastRecord($model, $columnName, $formattedDate, $prefix);
                    $lastCounter = 0;

                    if ($lastRecord !== null) {
                        $value = (string) $lastRecord->{$columnName};
                        $lastCounter = (int) substr($value, strlen($prefix) + strlen($formattedDate) + 2);
                    }
                    $cache->put($counterKey, $lastCounter, now()->addYear());
                });
        } catch (LockTimeoutException $e) {
            throw new Exception('Unable to initialize the unique number counter.', previous: $e);
        }

        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $counter = (int) $cache->increment($counterKey);
            $counterLength = max(4, strlen((string) $counter));
            $counterString = str_pad((string) $counter, $counterLength, '0', STR_PAD_LEFT);
            $newNumber = sprintf('%s-%s-%s', $prefix, $formattedDate, $counterString);

            if (! $model::query()->where($columnName, $newNumber)->exists()) {
                return $newNumber;
            }
            Diagnostics::record('base', 'identifiers', 'identifier.collision_retry', fn (): array => ['attempts' => $attempt], 'notice');
        }

        throw new Exception('Unable to generate unique number after maximum retries.');
    }

    /**
     * Generate an array of years from a given start to current year.
     */
    public static function generateYears(int $startYear = 1900, ?int $endYear = null): array
    {
        $endYear ??= (int) date('Y');

        return array_combine(range($endYear, $startYear), range($endYear, $startYear));
    }
}
