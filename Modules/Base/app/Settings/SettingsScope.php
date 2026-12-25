<?php

declare(strict_types=1);

namespace Modules\Base\Settings;

enum SettingsScope: string
{
    case Central = 'central';
    case Tenant = 'tenant';
    case Both = 'both';
}
