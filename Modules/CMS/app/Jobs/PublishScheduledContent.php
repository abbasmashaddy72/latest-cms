<?php

declare(strict_types=1);

namespace Modules\CMS\Jobs;

use Modules\CMS\Services\ContentLifecycle;
use Modules\Tenant\Jobs\ScheduledContextTask;
use RuntimeException;

class PublishScheduledContent extends ScheduledContextTask
{
    protected function module(): string
    {
        return 'cms';
    }

    protected function command(): string
    {
        return 'cms:publish-due';
    }

    protected function process(): void
    {
        $result = app(ContentLifecycle::class)->publishDue();
        if ($result['failed'] > 0 || $result['denied'] > 0) {
            throw new RuntimeException('Scheduled publication requires review.');
        }
    }
}
