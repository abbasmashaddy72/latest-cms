<?php

declare(strict_types=1);

return [
    'action_unconfirmed' => 'Check the operation history before retrying. If the problem continues, contact support.',
    'connection_lost' => [
        'Connection interrupted',
        'Check your connection and whether your change was saved before trying again.',
    ],
    'reasons' => [
        'client_inactive' => [
            'Workspace access suspended',
            'Contact your administrator to check the status of this workspace.',
        ],
        'client_provisioning' => [
            'Your workspace is being prepared',
            'Try again shortly. If setup takes longer than expected, contact support with the request reference.',
        ],
        'client_provisioning_failed' => [
            'Workspace setup could not finish',
            'Contact your administrator or support with the request reference so they can investigate setup.',
        ],
        'client_unavailable' => [
            'Workspace temporarily unavailable',
            'The workspace cannot connect to its data right now. Try again shortly, or contact support with the request reference.',
        ],
        'invalid_link' => [
            'This link is invalid or expired',
            'Open the original page and request a new link.',
        ],
        'maintenance' => [
            'Maintenance in progress',
            'This service is temporarily unavailable during maintenance. Try again later.',
        ],
        'module_unavailable' => [
            'Feature unavailable for this workspace',
            'Ask your administrator to check whether your plan includes this feature and whether it is enabled.',
        ],
        'panel_not_entitled' => [
            'Portal unavailable for this workspace',
            'Ask your administrator to check whether your plan and workspace settings include this portal.',
        ],
        'permission_denied' => [
            'You don’t have access to this action',
            'Ask your administrator to grant access if you need to perform this action.',
        ],
        'request_origin_rejected' => [
            'Request could not be verified',
            'Open the page directly on this site, refresh, and try again.',
        ],
    ],
    'statuses' => [
        400 => [
            'Invalid request',
            'Check the request or reopen the page and try again.',
        ],
        401 => [
            'Sign-in required',
            'Sign in again to continue.',
        ],
        402 => [
            'Active subscription required',
            'Ask your administrator to check the workspace subscription.',
        ],
        403 => [
            'You don’t have access to this action',
            'Ask your administrator to grant access if you need to perform this action.',
        ],
        404 => [
            'Page or record unavailable',
            'The requested page or record could not be found. Check the address or return to the list.',
        ],
        405 => [
            'Request method unavailable',
            'Open the page and use its available actions.',
        ],
        408 => [
            'Request timed out',
            'Check your connection and whether your change was saved before trying again.',
        ],
        409 => [
            'Request conflicts with current state',
            'Refresh the affected record and review its current state before trying again.',
        ],
        410 => [
            'Resource no longer available',
            'Return to the list or ask your administrator for an updated link.',
        ],
        413 => [
            'Request is too large',
            'Reduce the file size or submit fewer items at a time.',
        ],
        415 => [
            'Unsupported request format',
            'Use a supported file or request format and try again.',
        ],
        419 => [
            'Your session expired',
            'Your session expired before the request completed. Refresh the page, sign in again if needed, and retry.',
        ],
        422 => [
            'Check the submitted information',
            'Review the highlighted fields or update the request before trying again.',
        ],
        429 => [
            'Too many requests',
            'Too many requests were made in a short time. Wait before trying again.',
        ],
        500 => [
            'The request could not be completed',
            'Check whether your change was saved before retrying. If the problem continues, contact support with the request reference.',
        ],
        502 => [
            'Connected service unavailable',
            'A connected service returned an unusable response. Check whether your change was saved before retrying.',
        ],
        503 => [
            'Service temporarily unavailable',
            'Try again shortly. If the problem continues, contact support with the request reference.',
        ],
        504 => [
            'Connected service timed out',
            'Check whether your change was saved before trying again.',
        ],
    ],
];
