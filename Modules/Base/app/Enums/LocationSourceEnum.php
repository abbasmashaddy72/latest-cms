<?php

declare(strict_types=1);

namespace Modules\Base\Enums;

enum LocationSourceEnum: string
{
    case Gps = 'gps';
    case Map = 'map';
    case Search = 'search';
    case Manual = 'manual';
    case Import = 'import';
    case Api = 'api';
}
