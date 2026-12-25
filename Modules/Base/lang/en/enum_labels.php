<?php

declare(strict_types=1);

return [
    'attribute_type_enum' => [
        'checkbox' => 'Checkbox',
        'date' => 'Date',
        'datetime' => 'Date Time',
        'number' => 'Number',
        'radio' => 'Radio',
        'select' => 'Select',
        'text' => 'Text',
        'textarea' => 'Text Area',
    ],
    'location_provider_enum' => [
        'google_maps' => 'Google Maps',
        'openstreet_map' => 'OpenStreetMap',
    ],
    'location_source_enum' => [
        'api' => 'API',
        'gps' => 'GPS',
        'import' => 'Import',
        'manual' => 'Manual',
        'map' => 'Map',
        'search' => 'Search',
    ],
];
