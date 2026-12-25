<?php

declare(strict_types=1);

namespace Modules\Base\DTOs;

use InvalidArgumentException;

readonly class ActorContext
{
    public function __construct(public ?string $id = null, public ?string $guard = null, public array $permissions = [])
    {
        self::assertIdentity($id, $guard);
        self::assertPermissions($permissions);
    }

    private static function assertIdentity(?string $id, ?string $guard): void
    {
        if (($id === null) !== ($guard === null) || $id === '' || $guard === '') {
            throw new InvalidArgumentException('An actor requires both an opaque ID and guard, or neither.');
        }
    }

    private static function assertPermissions(array $permissions): void
    {
        foreach ($permissions as $permission) {
            if (! is_string($permission) || $permission === '') {
                throw new InvalidArgumentException('Actor permissions must be nonempty ability keys.');
            }
        }
    }
}
