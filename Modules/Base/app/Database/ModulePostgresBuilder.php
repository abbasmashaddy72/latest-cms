<?php

declare(strict_types=1);

namespace Modules\Base\Database;

use Illuminate\Database\Schema\PostgresBuilder;

/** Keep Laravel Schema metadata queries schema-aware for owned table names. */
class ModulePostgresBuilder extends PostgresBuilder
{
    public function parseSchemaAndTable($reference, $withDefaultSchema = null)
    {
        return parent::parseSchemaAndTable(ModuleTable::forPostgres($reference), $withDefaultSchema);
    }
}
