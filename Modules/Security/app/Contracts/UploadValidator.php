<?php

declare(strict_types=1);

namespace Modules\Security\Contracts;

use Illuminate\Http\UploadedFile;

interface UploadValidator
{
    public function validate(UploadedFile $file, bool $public = false): string;
}
