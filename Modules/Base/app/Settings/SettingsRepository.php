<?php

declare(strict_types=1);

namespace Modules\Base\Settings;

use Illuminate\Cache\CacheManager;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Throwable;

class SettingsRepository
{
    private const int CACHE_TTL_SECONDS = 300;

    public function __construct(private DatabaseManager $database, private CacheManager $cache, private Encrypter $encrypter) {}

    public function load(SettingsContext $context, string $group): array
    {
        $connection = $this->database->connection($context->connection);

        if ($connection->transactionLevel() > 0) {
            return $this->read($connection, $group);
        }

        $key = $context->cacheKey($group);

        try {
            $store = $this->cache->memo();
            $cached = $store->get($key);
        } catch (Throwable $exception) {
            report($exception);

            return $this->read($connection, $group);
        }

        if (is_array($cached)) {
            return $cached;
        }

        $rows = $this->read($connection, $group);

        try {
            $store->put($key, $rows, self::CACHE_TTL_SECONDS);
        } catch (Throwable $exception) {
            report($exception);
        }

        return $rows;
    }

    /** @param list<string> $groups */
    public function preload(SettingsContext $context, array $groups): void
    {
        $connection = $this->database->connection($context->connection);

        if ($connection->transactionLevel() > 0 || $groups === []) {
            return;
        }

        try {
            $store = $this->cache->memo();
            $missing = array_values(array_filter(
                array_unique($groups),
                static fn (string $group): bool => ! is_array($store->get($context->cacheKey($group))),
            ));
        } catch (Throwable $exception) {
            report($exception);

            return;
        }

        if ($missing === []) {
            return;
        }

        $grouped = $connection->table('settings')
            ->whereIn('group', $missing)
            ->get(['group', 'key', 'value', 'type'])
            ->groupBy('group');

        foreach ($missing as $group) {
            $rows = ($grouped->get($group) ?? collect())
                ->keyBy('key')
                ->map(static fn ($row): array => [
                    'key' => $row->key,
                    'value' => $row->value,
                    'type' => $row->type,
                ])->all();

            try {
                $store->put($context->cacheKey($group), $rows, self::CACHE_TTL_SECONDS);
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }

    public function save(SettingsContext $context, string $group, array $values): void
    {
        $connection = $this->database->connection($context->connection);
        $connection->transaction(function () use ($connection, $group, $values): void {
            $rows = [];

            foreach ($values as $key => $setting) {
                $rows[] = [
                    'group' => $group,
                    'key' => $key,
                    'value' => $setting['value'],
                    'type' => $setting['type'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            if ($rows) {
                $connection->table('settings')
                    ->upsert($rows, [
                        'group',
                        'key',
                    ], [
                        'value',
                        'type',
                        'updated_at',
                    ]);
            }
        });
        $connection->afterCommit(fn () => $this->forget($context, $group));
    }

    public function encrypt(string $value): string
    {
        return $this->encrypter->encrypt($value, false);
    }

    public function decrypt(string $value): string
    {
        return $this->encrypter->decrypt($value, false);
    }

    public function forget(SettingsContext $context, string $group): void
    {
        try {
            $this->cache->memo()->forget($context->cacheKey($group));
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private function read(Connection $connection, string $group): array
    {
        return $connection->table('settings')
            ->where('group', $group)
            ->get(['key', 'value', 'type'])
            ->keyBy('key')
            ->map(fn ($row): array => (array) $row)
            ->all();
    }
}
