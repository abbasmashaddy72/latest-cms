<?php

declare(strict_types=1);

namespace Modules\IAM\Authorization;

use InvalidArgumentException;
use Modules\Base\Contracts\PermissionMigration;
use Spatie\Permission\PermissionRegistrar;

/** Applies manifest-owned renames in the active database without expanding record scopes. */
final class PermissionMigrator implements PermissionMigration
{
    /**
     * @param list<string> $validPermissions
     * @return array{renamed:int, merged:int, retired:int}
     */
    public function migrate(string $guard, array $validPermissions, ?string $module = null): array
    {
        if ($guard !== (tenancy()->initialized ? 'tenant' : 'web')) {
            throw new InvalidArgumentException('Permission migration guard must match the active database context.');
        }

        $registrar = app(PermissionRegistrar::class);
        $model = $registrar->getPermissionClass();
        $connection = $model::query()->getConnection();
        $tables = (array) config('permission.table_names');
        $pivotKey = config('permission.column_names.permission_pivot_key') ?: 'permission_id';
        $counts = $connection->transaction(function () use ($guard, $validPermissions, $module, $model, $connection, $tables, $pivotKey): array {
            $counts = [
                'renamed' => 0,
                'merged' => 0,
                'retired' => 0,
            ];

            foreach ((array) config('insure360-shield.modules') as $key => $definition) {
                if ($module !== null && strcasecmp($module, $key) !== 0
                    && strcasecmp($module, (string) config('insure360-shield.module_namespaces.' . $key)) !== 0) {
                    continue;
                }

                foreach ($definition['permission_migrations'] ?? [] as $old => $new) {
                    if ($new !== null && ! in_array($new, $validPermissions, true)) {
                        continue;
                    }
                    $source = $model::query()
                        ->where('guard_name', $guard)
                        ->where('name', $old)
                        ->lockForUpdate()
                        ->first();

                    if ($source === null) {
                        continue;
                    }

                    if ($new === null) {
                        $source->delete();
                        $counts['retired']++;

                        continue;
                    }
                    $target = $model::query()
                        ->where('guard_name', $guard)
                        ->where('name', $new)
                        ->lockForUpdate()
                        ->first();

                    if ($target === null) {
                        $source->forceFill(['name' => $new])->save();
                        $counts['renamed']++;

                        continue;
                    }

                    foreach (['role_has_permissions', 'model_has_permissions'] as $pivot) {
                        $assignments = $connection->table($tables[$pivot])->where($pivotKey, $source->getKey())->get();

                        foreach ($assignments as $assignment) {
                            $values = (array) $assignment;
                            $values[$pivotKey] = $target->getKey();
                            $connection->table($tables[$pivot])->insertOrIgnore($values);
                        }
                    }
                    $source->delete();
                    $counts['merged']++;
                }
            }

            return $counts;
        });
        $registrar->forgetCachedPermissions();

        return $counts;
    }
}
