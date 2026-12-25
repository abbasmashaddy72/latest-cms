<?php

declare(strict_types=1);

return [
    'references' => ['enabled' => env('CMS_REFERENCES_ENABLED', false)],
    'enabled' => env('CMS_ENABLED', true),
    'header_type' => 'clean',
    'footer_type' => 'regular',
    'publishing' => ['batch_size' => 100, 'operator_ids' => []],
    'surface' => 'solid',
    'glass' => ['opacity' => 0.90, 'blur' => 12, 'radius' => 16],
    'blocks' => array_column(require __DIR__ . '/block-contracts.php', 'block_name'),
];
