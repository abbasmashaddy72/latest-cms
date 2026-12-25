<?php

declare(strict_types=1);

namespace Modules\Developer\Notifications;

use Modules\Base\Contracts\OperationalAlert;
use Modules\Comms\Services\MessageOutboxService;
use Modules\IAM\Models\CentralUser;
use Modules\Tenant\Services\ModuleManager;
use Modules\Tenant\Services\TenantContext;

class DeveloperOperationalAlert implements OperationalAlert
{
    public function enqueue(string $incidentKey, array $recipientIds, string $operationKey): bool
    {
        return app(TenantContext::class)->central(function () use ($incidentKey, $recipientIds, $operationKey): bool {
            if (! app(ModuleManager::class)->isAvailable('comms') || ! app(ModuleManager::class)->isAvailable('developer')) {
                return false;
            }
            $queued = false;

            foreach (array_slice(array_unique($recipientIds), 0, 10) as $id) {
                $actor = CentralUser::whereKey($id)->where('is_active', true)->first();

                if (! $actor || ! $actor->can('view_developer')) {
                    continue;
                }
                app(MessageOutboxService::class)->enqueuePayload(CentralUser::class, (string) $id, [
                    'subject' => 'Operational incident needs review',
                    'body' => 'An operational incident requires review. Sign in to the internal incidents screen. Reference: ' . substr(hash('sha256', $incidentKey), 0, 12),
                    'url' => null,
                    'authorization_subject' => ['owner' => 'developer', 'incident_fingerprint' => $incidentKey],
                ], $operationKey . ':' . $id);
                $queued = true;
            }

            return $queued;
        });
    }
}
