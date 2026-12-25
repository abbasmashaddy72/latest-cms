<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Base\Database\ModuleTable;

return new class extends Migration
{
    public function up(): void
    {
        $teams = config('permission.teams');
        $tableNames = config('permission.table_names');
        $columnNames = config('permission.column_names');
        $pivotRole = $columnNames['role_pivot_key'] ?? 'role_id';
        $pivotPermission = $columnNames['permission_pivot_key'] ?? 'permission_id';

        if (empty($tableNames) || ($teams && empty($columnNames['team_foreign_key'] ?? null))) {
            throw new RuntimeException('Permission table names and team keys must be configured.');
        }
        Schema::create(ModuleTable::name($tableNames['permissions'], 'iam'), function (Blueprint $table) {
            ModuleTable::comment($table, 'iam');
            // $table->engine('InnoDB');
            $table->bigIncrements('id');
            // permission id
            $table->string('name');
            // For MyISAM use string('name', 225); // (or 166 for InnoDB with Redundant/Compact row format)
            $table->string('guard_name');
            // For MyISAM use string('guard_name', 25);
            $table->unique(['name', 'guard_name']);
            $table->timestamps();
        });

        Schema::create(ModuleTable::name($tableNames['roles'], 'iam'), function (Blueprint $table) use ($teams, $columnNames) {
            ModuleTable::comment($table, 'iam');
            // $table->engine('InnoDB');
            $table->bigIncrements('id');

            // role id
            if ($teams || config('permission.testing')) {
                // permission.testing is a fix for sqlite testing
                $table->unsignedBigInteger($columnNames['team_foreign_key'])->nullable();
                $table->index($columnNames['team_foreign_key'], 'roles_team_foreign_key_index');
            }
            $table->string('name');
            // For MyISAM use string('name', 225); // (or 166 for InnoDB with Redundant/Compact row format)
            $table->string('guard_name');
            // For MyISAM use string('guard_name', 25);

            if ($teams || config('permission.testing')) {
                $table->unique([$columnNames['team_foreign_key'], 'name', 'guard_name']);
            } else {
                $table->unique(['name', 'guard_name']);
            }
            $table->uuid('authorization_version')->nullable();
            $table->timestamps();
        });

        Schema::create(ModuleTable::name($tableNames['model_has_permissions'], 'iam'), function (Blueprint $table) use ($tableNames, $columnNames, $pivotPermission, $teams) {
            ModuleTable::comment($table, 'iam');
            $table->foreignId($pivotPermission)->constrained($tableNames['permissions'])->cascadeOnDelete();
            $table->string('model_type');
            $table->unsignedBigInteger($columnNames['model_morph_key']);
            $table->index([$columnNames['model_morph_key'], 'model_type'], 'model_has_permissions_model_id_model_type_index');

            if ($teams) {
                $table->unsignedBigInteger($columnNames['team_foreign_key']);
                $table->index($columnNames['team_foreign_key'], 'model_has_permissions_team_foreign_key_index');
                $table->primary([$columnNames['team_foreign_key'], $pivotPermission, $columnNames['model_morph_key'], 'model_type'], 'model_has_permissions_permission_model_type_primary');
            } else {
                $table->primary([$pivotPermission, $columnNames['model_morph_key'], 'model_type'], 'model_has_permissions_permission_model_type_primary');
            }
        });

        Schema::create(ModuleTable::name($tableNames['model_has_roles'], 'iam'), function (Blueprint $table) use ($tableNames, $columnNames, $pivotRole, $teams) {
            ModuleTable::comment($table, 'iam');
            $table->foreignId($pivotRole)->constrained($tableNames['roles'])->cascadeOnDelete();
            $table->string('model_type');
            $table->unsignedBigInteger($columnNames['model_morph_key']);
            $table->index([$columnNames['model_morph_key'], 'model_type'], 'model_has_roles_model_id_model_type_index');

            if ($teams) {
                $table->unsignedBigInteger($columnNames['team_foreign_key']);
                $table->index($columnNames['team_foreign_key'], 'model_has_roles_team_foreign_key_index');
                $table->primary([$columnNames['team_foreign_key'], $pivotRole, $columnNames['model_morph_key'], 'model_type'], 'model_has_roles_role_model_type_primary');
            } else {
                $table->primary([$pivotRole, $columnNames['model_morph_key'], 'model_type'], 'model_has_roles_role_model_type_primary');
            }
        });

        Schema::create(ModuleTable::name($tableNames['role_has_permissions'], 'iam'), function (Blueprint $table) use ($tableNames, $pivotRole, $pivotPermission) {
            ModuleTable::comment($table, 'iam');
            $table->foreignId($pivotPermission)->constrained($tableNames['permissions'])->cascadeOnDelete();
            $table->foreignId($pivotRole)->constrained($tableNames['roles'])->cascadeOnDelete();
            $table->primary([$pivotPermission, $pivotRole], 'role_has_permissions_permission_id_role_id_primary');
        });
        app('cache')->store(config('permission.cache.store') !== 'default' ? config('permission.cache.store') : null)->forget(config('permission.cache.key'));
    }

    public function down(): void
    {
        $tableNames = config('permission.table_names');
        Schema::dropIfExists(ModuleTable::name($tableNames['role_has_permissions'], 'iam'));

        Schema::dropIfExists(ModuleTable::name($tableNames['model_has_roles'], 'iam'));

        Schema::dropIfExists(ModuleTable::name($tableNames['model_has_permissions'], 'iam'));

        Schema::dropIfExists(ModuleTable::name($tableNames['roles'], 'iam'));

        Schema::dropIfExists(ModuleTable::name($tableNames['permissions'], 'iam'));
    }
};
