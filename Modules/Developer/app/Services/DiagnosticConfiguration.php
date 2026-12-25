<?php

declare(strict_types=1);

namespace Modules\Developer\Services;

use Illuminate\Cache\Repository;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Modules\Base\Contracts\AuditEmitter;
use Modules\Base\Contracts\ContextProvider;
use Modules\Base\Diagnostics\Diagnostics;
use Modules\Base\DTOs\AuditRecord;
use Throwable;

class DiagnosticConfiguration
{
    private const KEY = 'developer:diagnostic-override:v2';

    private bool $reading = false;

    private float $readUntil = 0;

    private mixed $cachedOverride = null;

    public function effective(): array
    {
        $configuration = (array) config('diagnostics', []);

        if ($this->reading) {
            return [
                'enabled' => false,
                'modules' => [],
                'categories' => [],
            ];
        }

        if (config('developer.runtime_diagnostics_allowed', false) !== true) {
            return $configuration;
        }

        $this->reading = true;

        try {
            if (microtime(true) >= $this->readUntil) {
                $this->cachedOverride = $this->centralStore()->get(self::KEY);
                $this->readUntil = microtime(true) + 1;
            }
            $override = $this->cachedOverride;

            if (is_array($override) && ($override['expires_at'] ?? 0) > time()) {
                $configuration['base_policy'] = $configuration;

                foreach ((array) ($override['categories'] ?? []) as $module => $categories) {
                    foreach ((array) $categories as $category => $enabled) {
                        $path = 'modules.' . $module . '.categories.' . $category;
                        $node = Arr::get($configuration, $path);
                        Arr::set($configuration, $path, is_array($node) ? [...$node, 'enabled' => $enabled === true] : $enabled === true);
                    }
                }
                $configuration['temporary'] = ['operation' => $override['operation'], 'expires_at' => $override['expires_at']];
            }
        } catch (Throwable) {
            $configuration = [
                'enabled' => false,
                'modules' => [],
                'categories' => [],
            ];
            $configuration['runtime_state'] = 'unavailable; optional diagnostics denied';
        } finally {
            $this->reading = false;
        }

        return $configuration;
    }

    public function change(bool $enabled, string $module, string $category, int $minutes, string $reason): array
    {
        $module = Diagnostics::module($module);
        app(DeveloperAccess::class)->authorize('manage_developer_diagnostics');
        abort_unless(config('developer.runtime_diagnostics_allowed', false) === true, 403);
        validator(compact('minutes', 'reason'), ['minutes' => 'required|integer|min:1|max:60', 'reason' => 'required|string|min:15|max:1000'])->validate();
        validator(compact('module', 'category'), [
            'module' => ['required', 'regex:/^[a-z][a-z0-9_]*$/D'],
            'category' => ['required', 'regex:/^[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*)*$/D'],
        ])->validate();
        abort_unless(Arr::has((array) config('diagnostics.modules', []), $module . '.categories.' . $category), 422, 'Only configured diagnostic categories can be changed.');

        /** @var LockProvider $lockStore */
        $lockStore = $this->centralStore()->getStore();

        return $lockStore->lock(self::KEY . ':lock', 15)->block(3, function () use ($enabled, $module, $category, $minutes, $reason): array {
            app(DeveloperAccess::class)->authorize('manage_developer_diagnostics');
            $operation = (string) Str::uuid();
            $override = [
                'enabled' => $enabled,
                'categories' => [$module => [$category => $enabled]],
                'operation' => $operation,
                'expires_at' => time() + $minutes * 60,
            ];
            $audit = app(AuditEmitter::class);
            $context = app(ContextProvider::class)->current();
            $audit->emit(new AuditRecord('developer', 'diagnostics_override_requested', $context, $operation . ':requested', [
                ...$override,
                'reason' => $reason,
                'module' => $module,
                'category' => $category,
            ]));
            abort_unless($this->centralStore()->put(self::KEY, $override, now()->addMinutes($minutes)), 503, 'Diagnostic policy cache write failed.');
            $audit->emit(new AuditRecord('developer', 'diagnostics_override_saved', $context, $operation . ':saved', ['expires_at' => $override['expires_at']]));

            $this->cachedOverride = $override;
            $this->readUntil = microtime(true) + 1;

            return $override;
        });
    }

    private function centralStore(): Repository
    {
        $store = (string) config('cache.default', 'database');
        $configuration = (array) config('cache.stores.' . $store, []);
        $driver = $configuration['driver'] ?? null;
        abort_unless($driver === 'redis' || app()->environment('testing') && $driver === 'array', 503, 'Temporary diagnostics require a shared central Redis cache.');

        foreach (array_filter([$configuration['connection'] ?? null, $configuration['lock_connection'] ?? null]) as $connection) {
            abort_if(in_array($connection, (array) config('tenancy.redis.prefixed_connections', []), true), 503, 'Diagnostic policy cache cannot use a tenant-prefixed connection.');
        }

        /** @var Repository $repository */
        $repository = Cache::store($store);

        return $repository;
    }
}
