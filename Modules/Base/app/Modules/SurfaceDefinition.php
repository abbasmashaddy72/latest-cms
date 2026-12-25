<?php

declare(strict_types=1);

namespace Modules\Base\Modules;

use InvalidArgumentException;

readonly class SurfaceDefinition
{
    public function __construct(public string $key, public string $kind, public array $contexts, public array $permissions = [], public bool $commercial = false, public array $panels = [], public ?string $implementation = null)
    {
        ModuleDefinition::assertKey($key);

        if (! in_array($kind, [
            'route',
            'command',
            'job',
            'listener',
            'resource',
            'page',
            'widget',
            'service',
            'navigation',
            'relation_manager',
            'form',
            'table',
            'infolist',
            'action',
            'bulk_action',
            'settings',
        ], true) || $contexts === [] || array_diff($contexts, [
            'central',
            'tenant',
        ]) !== []) {
            throw new InvalidArgumentException('Invalid executable surface metadata.');
        }
    }
}
