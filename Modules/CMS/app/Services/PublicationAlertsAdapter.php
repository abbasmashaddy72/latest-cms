<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Modules\CMS\Contracts\PublicationAlerts as Contract;
use Modules\CMS\Models\PublicationEvent;
use Modules\Comms\Services\MessageOutboxService;
use Modules\IAM\Authorization\ActorBoundary;
use Modules\Tenant\Services\ModuleManager;

class PublicationAlertsAdapter implements Contract
{
    public function enqueue(Model $content, PublicationEvent $event): bool
    {
        if (! app(ModuleManager::class)->isAvailable('cms') || ! app(ModuleManager::class)->isAvailable('comms')) {
            return false;
        }
        $guard = tenancy()->initialized ? 'tenant' : 'web';
        $provider = config('auth.guards.' . $guard . '.provider');
        $class = config('auth.providers.' . $provider . '.model');
        $ids = array_slice(array_unique(array_filter([$content->getAttribute('scheduled_by_id'), ...(array) config('cms.publishing.operator_ids', [])])), 0, 10);
        $queued = false;

        foreach ($class::whereIn('id', $ids)->where('is_active', true)->get() as $actor) {
            if (! app(ActorBoundary::class)->allows($actor, $content) || ! Gate::forUser($actor)->allows('view', $content) || ! Gate::forUser($actor)->allows('update', $content)) {
                continue;
            }
            app(MessageOutboxService::class)->enqueue(
                $class,
                (string) $actor->getKey(),
                'Website publication needs review',
                'A website publication schedule could not complete. Open the CMS publishing widget and review the failed schedule. Reference: ' . substr($event->operation_hash, 0, 12),
                null,
                'cms-publication:' . $event->operation_hash . ':' . $actor->getKey()
            );
            $queued = true;
        }

        return $queued;
    }
}
