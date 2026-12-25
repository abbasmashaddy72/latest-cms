<?php

declare(strict_types=1);

namespace Modules\Filament\Enums;

enum PanelContext: string
{
    case Central = 'central';
    case Tenant = 'tenant';

    public function namespace(): string
    {
        return match ($this) {
            self::Central => 'Central',
            self::Tenant => 'Tenant',
        };
    }
}
