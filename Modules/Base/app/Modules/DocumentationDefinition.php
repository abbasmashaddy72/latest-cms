<?php

declare(strict_types=1);

namespace Modules\Base\Modules;

use InvalidArgumentException;

readonly class DocumentationDefinition
{
    public function __construct(public string $key, public string $source, public string $title, public string $version = '1.0', public string $audience = 'internal', public string $permission = 'view_documentation')
    {
        if (! preg_match('/^[a-z][a-z0-9-]*$/D', $key) || ! preg_match('/^\d+\.\d+$/D', $version) || ! in_array($audience, [
            'internal',
            'operations',
        ], true) || $title === '' || $permission === '') {
            throw new InvalidArgumentException('Invalid documentation metadata.');
        }

        if (str_starts_with($source, '/') || str_contains($source, '..') || ! str_ends_with($source, '.md')) {
            throw new InvalidArgumentException('Documentation source must be a repository Markdown path.');
        }
    }
}
