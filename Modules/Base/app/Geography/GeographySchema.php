<?php

declare(strict_types=1);

namespace Modules\Base\Geography;

use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;

/** The shared SQLite snapshot is reference data, never an application migration target. */
class GeographySchema
{
    public const TABLES = [
        'countries',
        'states',
        'cities',
        'regions',
        'subregions',
        'postcodes',
    ];

    public static function paths(): array
    {
        return [];
    }

    public static function validate(): array
    {
        $name = config('base.geography_connection');
        $connection = DB::connection($name);

        if ($connection->getDriverName() !== 'sqlite') {
            throw new RuntimeException('Geographic reference data must use the shared SQLite connection.');
        }
        $path = $connection->getDatabaseName();
        if ($path !== ':memory:') {
            self::validateFile($path, is_file($path . '.sha256') ? trim(file_get_contents($path . '.sha256')) : null);
        }
        $schema = $connection->getSchemaBuilder();
        $counts = [];

        foreach (self::TABLES as $table) {
            if (! $schema->hasTable($table)) {
                throw new RuntimeException('The configured geographic SQLite snapshot is missing table: ' . $table);
            }
            $counts[$table] = $connection->table($table)->count();
        }

        return $counts;
    }

    /** Validate the artifact without booting Laravel or opening it for writes. */
    public static function validateFile(string $path, ?string $sha256 = null): array
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException('Geography snapshot is missing or unreadable: ' . $path);
        }
        $header = file_get_contents($path, false, null, 0, 100);
        if (str_starts_with((string) $header, 'version https://git-lfs.github.com/spec/v1')) {
            throw new RuntimeException('Geography snapshot is a Git LFS pointer. Hydrate the release LFS object before Composer or Artisan runs.');
        }
        if (! str_starts_with((string) $header, "SQLite format 3\0")) {
            throw new RuntimeException('Geography snapshot is not a SQLite database: ' . $path);
        }
        if ($sha256 !== null && (! preg_match('/^[a-f0-9]{64}$/', $sha256) || ! hash_equals($sha256, hash_file('sha256', $path)))) {
            throw new RuntimeException('Geography snapshot SHA-256 does not match the release artifact.');
        }
        $database = new PDO('sqlite:file:' . str_replace('%2F', '/', rawurlencode(realpath($path))) . '?mode=ro');
        $database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        if ($database->query('PRAGMA quick_check')->fetchAll(PDO::FETCH_COLUMN) !== ['ok']) {
            throw new RuntimeException('Geography snapshot failed SQLite integrity verification.');
        }
        $counts = [];
        foreach (self::TABLES as $table) {
            $counts[$table] = (int) $database->query('SELECT COUNT(*) FROM "' . $table . '"')->fetchColumn();
            if ($counts[$table] === 0) {
                throw new RuntimeException('Geography snapshot contains no records in table: ' . $table);
            }
        }

        return $counts;
    }
}
