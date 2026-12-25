<?php

declare(strict_types=1);

namespace Modules\Filament\Imports\Exceptions;

use Filament\Actions\Imports\Exceptions\RowImportFailedException;

class MultiErrorImport extends RowImportFailedException
{
    public array $errors = [];

    public static function fromMessages(array $messages): self
    {
        $instance = new self("Row failed:\n" . implode(PHP_EOL, $messages));
        $instance->errors = $messages;

        return $instance;
    }
}
