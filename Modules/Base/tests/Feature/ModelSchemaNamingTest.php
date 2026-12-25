<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;
use Illuminate\Database\Eloquent\Relations\HasOneOrManyThrough;
use Illuminate\Database\Eloquent\Relations\MorphOneOrMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Modules\Base\Database\ModuleMigrationCatalog;
use Modules\IAM\Models\BaseUser;
use Modules\InCore\Models\FinancialReportRow;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use Tests\Support\FilamentRuntimeTestCase;
use Throwable;

class ModelSchemaNamingTest extends FilamentRuntimeTestCase
{
    public function test_module_models_and_relationship_keys_resolve_their_migrated_tables(): void
    {
        $this->enterPanel('insure360');
        $models = [];
        $relationships = [];
        $errors = [];
        $moduleFiles = [];
        foreach (glob(base_path('Modules/*/app/Models')) as $directory) {
            foreach (File::allFiles($directory) as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                $relative = str_replace(base_path() . '/', '', $file->getPathname());
                $class = str_replace(['/', '.php'], ['\\', ''], str_replace('/app/', '/', $relative));
                $moduleFiles[$class] = $relative;
            }
        }
        foreach ($moduleFiles as $class => $source) {
            if (! class_exists($class) && ! trait_exists($class) && ! interface_exists($class)) {
                $errors[] = $source . ': PSR-4 class/file name does not resolve';

                continue;
            }
            $reflection = new ReflectionClass($class);
            if ($reflection->isAbstract() || ! $reflection->isSubclassOf(Model::class)) {
                continue;
            }

            try {
                $model = new $class;
                $schema = $model->getConnection()->getSchemaBuilder();
                $table = $model->getTable();
                $models[$class] = [
                    'table' => $table,
                    'conventional_table' => Str::snake(Str::pluralStudly(class_basename($class))),
                    'connection' => $model->getConnectionName(),
                ];
                $sharedActor = $model instanceof BaseUser;
                if ($table !== $models[$class]['conventional_table'] && ! ($sharedActor && $table === 'users')) {
                    $errors[] = $class . ': table must use native inference: ' . $table;
                }
                $getTable = $reflection->getMethod('getTable');
                if (str_starts_with((string) $getTable->getFileName(), base_path('Modules/'))) {
                    $errors[] = $class . ': unnecessary module getTable override';
                }
                $tableProperty = $reflection->getProperty('table')->getDeclaringClass();
                if (! $sharedActor && str_starts_with((string) $tableProperty->getFileName(), base_path('Modules/'))
                    && ($reflection->getDefaultProperties()['table'] ?? null) !== null) {
                    $errors[] = $class . ': unnecessary explicit table mapping';
                }
                if ($sharedActor) {
                    $models[$class]['compatibility'] = 'Shared users schema on separate Central/Tenant connections; explicit root actor names.';
                }
                if ($model instanceof FinancialReportRow) {
                    $models[$class]['scope'] = 'read-only authorized query projection; no physical table';

                    continue;
                }
                if (! $schema->hasTable($table)) {
                    $errors[] = $class . ': missing table ' . $table;

                    continue;
                }
                $this->checkColumn($model, $model->getKeyName(), $class, $errors);
                foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                    $return = $method->getReturnType();
                    if ($method->getNumberOfRequiredParameters() > 0 || ! $return instanceof ReflectionNamedType
                        || ! is_a($return->getName(), Relation::class, true)
                        || ! str_starts_with((string) $method->getFileName(), base_path('Modules/'))) {
                        continue;
                    }
                    $key = $class . '::' . $method->getName();

                    try {
                        $relation = Relation::noConstraints(fn () => $method->invoke($model));
                        if ($relation instanceof MorphTo) {
                            $relationships[$key] = [
                                'kind' => $relation::class,
                                'scope' => 'polymorphic target requires persisted morph identity',
                            ];
                            $this->checkColumn($model, $relation->getForeignKeyName(), $key, $errors);
                            $this->checkColumn($model, $relation->getMorphType(), $key, $errors);

                            continue;
                        }
                        $related = $relation->getRelated();
                        $relationships[$key] = [
                            'kind' => $relation::class,
                            'related' => $related::class,
                            'table' => $related->getTable(),
                        ];
                        if ($relation instanceof BelongsTo) {
                            $this->checkColumn($model, $relation->getForeignKeyName(), $key, $errors);
                            $this->checkColumn($related, $relation->getOwnerKeyName(), $key, $errors);
                            $this->checkForeignKey($model, $relation->getForeignKeyName(), $related, $relation->getOwnerKeyName(), $key, $errors);
                        } elseif ($relation instanceof HasOneOrMany) {
                            $this->checkColumn($related, $relation->getForeignKeyName(), $key, $errors);
                            $this->checkColumn($model, $relation->getLocalKeyName(), $key, $errors);
                            $this->checkForeignKey($related, $relation->getForeignKeyName(), $model, $relation->getLocalKeyName(), $key, $errors);
                            if ($relation instanceof MorphOneOrMany) {
                                $this->checkColumn($related, $relation->getMorphType(), $key, $errors);
                            }
                        } elseif ($relation instanceof BelongsToMany) {
                            $pivot = $relation->newPivot();
                            $this->checkColumn($pivot, $relation->getForeignPivotKeyName(), $key, $errors);
                            $this->checkColumn($pivot, $relation->getRelatedPivotKeyName(), $key, $errors);
                            $this->checkColumn($model, $relation->getParentKeyName(), $key, $errors);
                            $this->checkColumn($related, $relation->getRelatedKeyName(), $key, $errors);
                            $this->checkForeignKey($pivot, $relation->getForeignPivotKeyName(), $model, $relation->getParentKeyName(), $key, $errors);
                            $this->checkForeignKey($pivot, $relation->getRelatedPivotKeyName(), $related, $relation->getRelatedKeyName(), $key, $errors);
                        } elseif ($relation instanceof HasOneOrManyThrough) {
                            $through = $relation->getParent();
                            $this->checkColumn($through, $relation->getFirstKeyName(), $key, $errors);
                            $this->checkColumn($through, $relation->getSecondLocalKeyName(), $key, $errors);
                            $this->checkColumn($related, $relation->getForeignKeyName(), $key, $errors);
                            $this->checkColumn($model, $relation->getLocalKeyName(), $key, $errors);
                        } else {
                            $relationships[$key]['scope'] = 'other relation type: table checked; specialized keys require owner tests';
                            if (! $related->getConnection()->getSchemaBuilder()->hasTable($related->getTable())) {
                                $errors[] = $key . ': missing related table ' . $related->getTable();
                            }
                        }
                    } catch (Throwable $exception) {
                        $errors[] = $key . ': ' . $exception::class . ': ' . $exception->getMessage();
                    }
                }
            } catch (Throwable $exception) {
                $errors[] = $class . ': ' . $exception::class . ': ' . $exception->getMessage();
            }
        }
        $directory = base_path('storage/test-reports/native-model-naming-2026-11-03');
        if (! is_dir($directory)) {
            mkdir($directory, 0700, true);
        }
        $databaseDirectory = $this->app->databasePath();
        $this->app->useDatabasePath(base_path('database'));

        try {
            $catalogues = [
                'central' => app(ModuleMigrationCatalog::class)->files('central'),
                'tenant' => app(ModuleMigrationCatalog::class)->files('tenant'),
            ];
        } finally {
            $this->app->useDatabasePath($databaseDirectory);
        }
        file_put_contents($directory . '/inventory.json', json_encode([
            'module_model_files' => $moduleFiles,
            'migration_catalogues' => $catalogues,
            'models' => $models,
            'relationships' => $relationships,
            'errors' => $errors,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
        self::assertGreaterThan(150, count($models));
        self::assertGreaterThan(100, count($relationships));
        self::assertSame([], $errors, implode("\n", $errors));
    }

    private function checkForeignKey(Model $child, string $column, Model $parent, string $owner, string $relationship, array &$errors): void
    {
        if ($owner !== $parent->getKeyName() || $child->getConnection() !== $parent->getConnection()) {
            return;
        }
        foreach ($child->getConnection()->getSchemaBuilder()->getForeignKeys($child->getTable()) as $foreignKey) {
            if ($foreignKey['columns'] === [$column]
                && ($foreignKey['foreign_table'] !== $parent->getTable() || $foreignKey['foreign_columns'] !== [$owner])) {
                $errors[] = $relationship . ': declared FK target disagrees with ' . $parent->getTable() . '.' . $owner;
            }
        }
    }

    private function checkColumn(Model $model, string $column, string $relationship, array &$errors): void
    {
        $schema = $model->getConnection()->getSchemaBuilder();
        if (! $schema->hasColumn($model->getTable(), $column)) {
            $errors[] = $relationship . ': missing ' . $model->getTable() . '.' . $column;
        }
    }
}
