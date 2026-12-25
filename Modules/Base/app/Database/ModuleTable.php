<?php

declare(strict_types=1);

namespace Modules\Base\Database;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/** Central registry for physical table names. Never qualify flat-engine tables. */
final class ModuleTable
{
    public static function schemas(): array
    {
        return (array) config('module_tables.schemas', []);
    }

    public static function owner(string $table): ?string
    {
        $owner = config('module_tables.tables.' . $table);

        if ($owner !== null) {
            return $owner;
        }

        // Respect supported package table-name overrides without hardcoding them.
        foreach (config('permission.table_names', []) as $name) {
            if ($name === $table) {
                return 'iam';
            }
        }

        $dynamic = [
            'comms' => [
                'mails.database.tables.mails',
                'mails.database.tables.attachments',
                'mails.database.tables.events',
                'mails.database.tables.polymorph',
                'mails.database.tables.recipients',
            ],
        ];

        foreach ($dynamic as $module => $keys) {
            foreach ($keys as $key) {
                if (config($key) === $table) {
                    return $module;
                }
            }
        }

        return null;
    }

    /** Use an explicit owner for dynamic-name package migrations. */
    public static function name(string $table, ?string $owner = null, ?string $connection = null): string
    {
        if (str_contains($table, '.')) {
            return $table;
        }

        $registered = self::owner($table);

        if ($owner !== null && $registered !== null && $registered !== $owner) {
            throw new LogicException('Table [' . $table . '] is owned by [' . $registered . '], not [' . $owner . '].');
        }

        if (DB::connection($connection)->getDriverName() !== 'pgsql') {
            return $table;
        }

        $owner ??= $registered;

        if ($owner === null) {
            return $table;
        }

        if (! in_array($owner, self::schemas(), true) || ! preg_match('/^[a-z][a-z0-9_]*$/D', $table)) {
            throw new InvalidArgumentException('Invalid module table ownership or identifier.');
        }

        return $owner . '.' . $table;
    }

    /** Used by PostgreSQL metadata introspection without resolving another connection. */
    public static function forPostgres(string $table): string
    {
        if (str_contains($table, '.')) {
            return $table;
        }

        $owner = self::owner($table);

        return $owner === null ? $table : $owner . '.' . $table;
    }

    /** MySQL and MariaDB support actual table comments; SQLite does not. */
    public static function comment(Blueprint $table, string $owner): void
    {
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $table->comment('module: ' . $owner);
        }
    }
}
