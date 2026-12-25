<?php

declare(strict_types=1);

namespace Modules\CMS\Support;

/** Existing CMS public entry point delegates to the shared Security owner. */
class SafeUrl
{
    public static function resolve(?string $value): string
    {
        return \Modules\Security\Input\SafeUrl::resolve($value);
    }
}
