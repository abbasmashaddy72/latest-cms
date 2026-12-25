<?php

declare(strict_types=1);

namespace Modules\Base\Database;

use Illuminate\Database\Migrations\Migrator;
use LogicException;

/** Adds ownership checks to Laravel; batches, locking, events and history remain native. */
class OwnedMigrator extends Migrator
{
    public function runPending(array $migrations, array $options = []): void
    {
        $database = $this->resolveConnection($this->connection);

        if ($database->getDriverName() === 'pgsql') {
            $searchPath = $database->getConfig('search_path');
            $configured = is_array($searchPath) ? $searchPath : explode(',', (string) $searchPath);
            $configured = array_map(static fn (string $schema): string => trim($schema, " \t\n\r\0\x0B\""), $configured);
            $missing = array_diff(ModuleTable::schemas(), $configured);

            if ($missing !== []) {
                throw new LogicException('PostgreSQL search_path excludes module schemas: ' . implode(', ', $missing));
            }

            foreach (ModuleTable::schemas() as $schema) {
                if ($schema === 'public') {
                    continue;
                }

                if (! preg_match('/^[a-z][a-z0-9_]*$/D', $schema)) {
                    throw new LogicException('Invalid module database schema identifier.');
                }

                $database->statement('CREATE SCHEMA IF NOT EXISTS "' . $schema . '"');
            }
        }

        app(MigrationPreflight::class)->assertCompatible($migrations, $database->getSchemaBuilder());
        parent::runPending($migrations, $options);
    }

    public function usingConnection($name, callable $callback): mixed
    {
        $connection = $name ? $name : $this->resolver->getDefaultConnection();
        $central = (string) config('base.central_connection');

        if ($central !== config('tenancy.database.central_connection', $central)) {
            throw new LogicException('Base and tenancy must declare the same central database connection.');
        }

        if ($connection !== $central && $connection !== config('base.geography_connection')) {
            $target = $this->resolveConnection($connection)->getConfig();
            $landlord = $this->resolveConnection($central)->getConfig();

            if ($this->databaseIdentity($target) === $this->databaseIdentity($landlord)
                && ! (($target['driver'] ?? null) === 'sqlite' && ($target['database'] ?? null) === ':memory:')) {
                throw new LogicException('A tenant migration connection cannot point at the central database.');
            }
        }

        return parent::usingConnection($name, $callback);
    }

    public function getMigrationFiles($paths): array
    {
        $catalog = app(ModuleMigrationCatalog::class);
        $connection = $this->connection;

        if (! $connection) {
            $connection = $this->resolver->getDefaultConnection();
        }
        $central = (string) config('base.central_connection');
        $context = $connection === $central ? 'central' : 'tenant';
        // Laravel treats an absent default directory as an empty migration set. Some modules
        // (such as Portal) have no schema, so an empty registration is valid.
        $defaults = [database_path('migrations'), database_path('migrations/tenant')];
        $paths = array_filter((array) $paths, fn (string $path): bool => is_dir($path) || is_file($path) || ! in_array($path, $defaults, true));
        $files = $catalog->expand($paths);

        foreach ($files as $file) {
            $catalog->ownership($file);
        }

        if ($connection === config('base.geography_connection') && $connection !== $central) {
            $allowed = [];
        } else {
            $allowed = $catalog->files($context);
        }

        return array_filter($files, fn (string $file): bool => in_array($file, $allowed, true));
    }

    public function paths(): array
    {
        return array_values(array_filter(parent::paths(), fn (string $path): bool => is_dir($path) || is_file($path)));
    }

    protected function runMigration($migration, $method, $name = null): void
    {
        $connection = $this->connection;

        if (! $connection) {
            $connection = $this->resolver->getDefaultConnection();
        }

        if ($migration->getConnection() !== null && $migration->getConnection() !== $connection) {
            throw new LogicException('Migration connection differs from its migration repository connection.');
        }
        parent::runMigration($migration, $method, $name);
    }

    private function databaseIdentity(array $connection): array
    {
        $driver = $connection['driver'] ?? null;
        $database = $connection['database'] ?? null;

        if ($driver === 'sqlite') {
            $resolvedPath = is_string($database) ? realpath($database) : false;

            return [$driver, $resolvedPath !== false ? $resolvedPath : $database];
        }

        return [
            in_array($driver, ['mysql', 'mariadb'], true) ? 'mysql' : $driver,
            $connection['host'] ?? null,
            $connection['port'] ?? null,
            $connection['unix_socket'] ?? null,
            $database,
        ];
    }
}
