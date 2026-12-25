<?php

declare(strict_types=1);

namespace Modules\IAM\Console;

use Illuminate\Console\Events\CommandFinished;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Modules\Base\Diagnostics\Diagnostics;
use Modules\Base\Diagnostics\ModuleLog;
use Modules\Tenant\Services\TenantContext;
use RuntimeException;
use Throwable;

/**
 * After successful database setup, synchronize registered Shield permissions.
 * Never executes during HTTP requests, failed commands or dry-run migrations.
 * Tenant migrations are synchronized after the outer tenants:migrate command
 * completes, not during a nested per-tenant migrate event.
 */
final class SyncPermissionsAfterDatabaseCommand
{
    private bool $running = false;

    /**
     * Targeted seeders should not trigger a global Shield reconciliation.
     * Root database seeding and schema migrations still synchronize permissions.
     */
    public static function shouldSyncAfterSeed(?string $seederClass): bool
    {
        $class = ltrim(trim($seederClass ?? ''), '\\');

        return $class === '' || in_array($class, [
            'DatabaseSeeder',
            'Database\\Seeders\\DatabaseSeeder',
        ], true);
    }

    public function handle(CommandFinished $event): void
    {
        if ($this->running || $event->exitCode !== 0 || app()->runningUnitTests()) {
            return;
        }

        $command = $event->command;
        $central = in_array($command, ['migrate', 'migrate:fresh', 'db:seed'], true);
        $tenant = in_array($command, ['tenants:migrate', 'tenants:migrate-fresh', 'tenants:seed'], true);

        if ((! $central && ! $tenant) || $event->input->hasParameterOption('--pretend')) {
            return;
        }

        if ($command === 'db:seed' && ! self::shouldSyncAfterSeed($event->input->getOptions()['class'] ?? null)) {
            return;
        }

        // Inner migrate calls are invoked while tenancy is initialized. The
        // outer tenants:migrate handler will generate once context is restored.
        if (app(TenantContext::class)->current() !== null) {
            return;
        }

        $connection = (string) config('base.central_connection', config('database.default'));

        if (! $this->hasPermissionSchema($connection)) {
            Diagnostics::record('iam', 'permissions', 'shield.permission_generation.deferred', fn (): array => [
                'command' => $command,
                'reason' => 'central_permission_schema_not_ready',
            ], 'debug');

            return;
        }

        $this->running = true;

        try {
            $options = ['--scope' => $central ? 'central' : 'tenant'];
            // Explicit tenant selections should never trigger generation for
            // other tenants. Each tenant still receives all three guards.
            $ids = $tenant ? array_values(array_filter((array) ($event->input->getOptions()['tenants'] ?? []), 'is_scalar')) : [];
            $selections = $ids !== [] ? array_map(static fn ($id): array => [
                ...$options,
                '--tenant' => (string) $id,
            ], $ids) : [$options];

            foreach ($selections as $selection) {
                $exitCode = Artisan::call('permissions:generate', $selection);

                if ($exitCode !== 0) {
                    $scope = (string) $selection['--scope'];
                    $message = "Shield permission synchronization failed after {$command} for scope [{$scope}] (exit code {$exitCode}).";

                    if (! app()->isProduction()) {
                        $output = trim(Artisan::output());

                        if ($output !== '') {
                            $message .= "\n" . mb_substr($output, -4000);
                        }
                    }

                    throw new RuntimeException($message);
                }
            }

            Diagnostics::record('iam', 'permissions', 'shield.permission_generation.database_command_completed', fn (): array => [
                'command' => $command,
                'scope' => $options['--scope'],
            ], 'debug');
        } catch (Throwable $exception) {
            ModuleLog::write('iam', 'permissions', 'shield.permission_generation.database_command_failed', 'error', [
                'command' => $command,
                'exception_class' => $exception::class,
            ]);

            throw $exception;
        } finally {
            $this->running = false;
        }
    }

    private function hasPermissionSchema(string $connection): bool
    {
        return Schema::connection($connection)->hasTable('permissions')
            && Schema::connection($connection)->hasTable('roles')
            && Schema::connection($connection)->hasTable('role_has_permissions');
    }
}
