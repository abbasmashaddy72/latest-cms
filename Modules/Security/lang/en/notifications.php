<?php

declare(strict_types=1);

return [
    'prune_operational_events' => [
        'success' => [
            'description' => 'Deleted :deleted events. Receipt: :operation',
            'title' => 'Operational Event Retention Completed',
        ],
    ],
    'prune_quarantine' => [
        'info' => [
            'description' => 'Deleted :deleted objects; :failed failed. Receipt: :operation',
            'title' => 'Quarantine Retention Completed',
        ],
    ],
];
