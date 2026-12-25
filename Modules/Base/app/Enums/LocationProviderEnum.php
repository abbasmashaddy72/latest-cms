<?php

declare(strict_types=1);

namespace Modules\Base\Enums;

enum LocationProviderEnum: string
{
    case OpenStreetMap = 'openstreet_map';
    case GoogleMaps = 'google_maps';
}
