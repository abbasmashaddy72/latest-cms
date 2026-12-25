<?php

declare(strict_types=1);

namespace Modules\Base\Database;

use Illuminate\Database\PostgresConnection;

class ModulePostgresConnection extends PostgresConnection
{
    public function getSchemaBuilder()
    {
        if ($this->schemaGrammar === null) {
            $this->useDefaultSchemaGrammar();
        }

        return new ModulePostgresBuilder($this);
    }
}
