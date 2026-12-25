<?php

declare(strict_types=1);
use Modules\Developer\Models\Issue;
use Modules\Developer\Models\IssueAnalysisRequest;
use Modules\Developer\Models\IssueDelivery;

// Null inherits global/module/category defaults; false disables this scope.
return [
    'enabled' => null,
    'level' => null,
    'excluded_models' => [
        Issue::class,
        IssueAnalysisRequest::class,
        IssueDelivery::class,
    ],
    'categories' => [
        'console' => [
            'started' => null,
            'completed' => null,
            'failed' => null,
        ],
        'resources' => [
            'authorized' => null,
            'started' => null,
            'completed' => null,
            'failed' => null,
        ],
        'models' => [
            'creating' => null,
            'created' => null,
            'updating' => null,
            'updated' => null,
            'deleting' => null,
            'deleted' => null,
            'restoring' => null,
            'restored' => null,
            'forceDeleting' => null,
            'forceDeleted' => null,
            'trashed' => null,
            'replicating' => null,
            'retrieved' => false,
            'saving' => false,
            'saved' => false,
        ],
        'actions' => [
            'started' => null,
            'completed' => null,
            'failed' => null,
        ],
        'notifications' => [
            'sending' => null,
            'sent' => null,
            'failed' => null,
        ],
        'jobs' => [
            'dispatched' => null,
            'started' => null,
            'completed' => null,
            'retrying' => null,
            'failed' => null,
        ],
        'events' => ['dispatched' => null],
        'database' => [
            'executed' => null,
            'slow' => null,
        ],
        'services' => [
            'started' => null,
            'completed' => null,
            'failed' => null,
            'called' => null,
        ],
        'policies' => ['evaluated' => null],
        'api' => [
            'started' => null,
            'completed' => null,
            'failed' => null,
        ],
        'availability' => null,
        'requests' => [
            'started' => null,
            'completed' => null,
            'failed' => null,
        ],
        'livewire' => [
            'started' => null,
            'completed' => null,
            'failed' => null,
        ],
        'widgets' => [
            'started' => null,
            'completed' => null,
            'failed' => null,
        ],
        'schedule' => [
            'started' => null,
            'completed' => null,
            'failed' => null,
        ],
        'integrations' => [
            'started' => null,
            'completed' => null,
            'failed' => null,
        ],
        'frontend' => [
            'javascript' => [
                'error' => null,
                'promise_rejected' => null,
            ],
            'alpine' => [
                'initialized' => null,
                'expression_failed' => null,
            ],
            'livewire' => [
                'response' => null,
                'failed' => null,
            ],
            'requests' => [
                'request_completed' => null,
                'request_failed' => null,
            ],
        ],
        'performance' => env('APP_ENV') === 'local',
        'issue_analysis' => null,
        'issue_email' => null,
    ],
];
