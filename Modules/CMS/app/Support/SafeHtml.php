<?php

declare(strict_types=1);

namespace Modules\CMS\Support;

/** Existing CMS public entry point delegates to the shared Security owner. */
class SafeHtml
{
    public static function clean(?string $value): string
    {
        return \Modules\Security\Input\SafeHtml::clean($value);
    }
}
