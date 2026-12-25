<?php

declare(strict_types=1);

return [
    'unavailable' => 'Unavailable',
    'widget' => [
        'stats' => [
            'publishing_health' => [
                'broken_block_sample' => [
                    'description' => 'First 100 authorized section records; this is a bounded sample',
                    'title' => 'Broken block sample',
                ],
                'drafts_and_review' => [
                    'description' => 'Content awaiting editorial review',
                    'title' => 'Drafts and review',
                ],
                'missing_media_sample' => [
                    'description' => 'First 100 CMS media records; full media inventory remains a deployment check',
                    'title' => 'Missing media sample',
                ],
                'publication_schedules' => [
                    'description' => 'Dates use the configured editorial timezone',
                    'title' => 'Publication schedules',
                ],
                'publishing_needs_review' => [
                    'description' => 'Open the content record to review and recover its schedule',
                    'title' => 'Publishing needs review',
                ],
                'website_content' => [
                    'description' => 'Your current access does not allow content diagnostics.',
                    'title' => 'Website content',
                ],
            ],
        ],
    ],
];
