<?php

declare(strict_types=1);

namespace Modules\Security\Services;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Modules\IAM\Models\CentralUser;
use Modules\IAM\Models\TenantUser;
use Modules\Security\Contracts\SecurityNotifier;
use Modules\Security\Models\SecurityEvent;
use Modules\Tenant\Models\Tenant;
use Modules\Tenant\Services\TenantContext;

class CentralSecurityNotifier implements SecurityNotifier
{
    public function deliver(SecurityEvent $event): void
    {
        if ($event->severity !== 'critical' && $event->event_type !== 'security.digest') {
            return;
        }
        // Explicit central SQL avoids using tenant-bound permission models/cache or switching an open tenant transaction.
        $connection = DB::connection(config('tenancy.database.central_connection'));

        foreach (CentralUser::query()->where('is_active', true)->get() as $operator) {
            $types = [
                CentralUser::class,
                $operator->getMorphClass(),
            ];
            $direct = $connection->table('model_has_permissions')
                ->join('permissions', 'permissions.id', '=', 'model_has_permissions.permission_id')
                ->whereIn('model_type', $types)
                ->where('model_id', $operator->id)
                ->where('permissions.guard_name', 'web')
                ->where('permissions.name', 'view_all_security_events')
                ->exists();
            $role = $connection->table('model_has_roles')
                ->join('role_has_permissions', 'role_has_permissions.role_id', '=', 'model_has_roles.role_id')
                ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
                ->whereIn('model_type', $types)
                ->where('model_id', $operator->id)
                ->where('permissions.guard_name', 'web')
                ->where('permissions.name', 'view_all_security_events')
                ->exists();
            $affected = ($event->properties['actor_guard'] ?? null) === 'web' && (string) $operator->id === $event->actor_key;

            if (! $direct && ! $role && ! $affected) {
                continue;
            }
            $this->write($connection, $operator->getMorphClass(), (int) $operator->id, $event);
        }

        if ($event->tenant_key && ($event->properties['actor_guard'] ?? null) === 'tenant' && $event->actor_key !== null) {
            $deliver = function () use ($event): void {
                $tenant = Tenant::find($event->tenant_key);

                if (! $tenant || ! $tenant->is_active) {
                    return;
                }
                app(TenantContext::class)->run($tenant, function () use ($event): void {
                    $actor = TenantUser::whereKey($event->actor_key)->where('is_active', true)->first();

                    if ($actor) {
                        $this->write($actor->getConnection(), $actor->getMorphClass(), (int) $actor->id, $event);
                    }
                });
            };

            if (tenancy()->initialized) {
                DB::connection('tenant')->afterCommit($deliver);
            } else {
                $deliver();
            }
        }
    }

    private function write(Connection $connection, string $type, int $id, SecurityEvent $event): void
    {
        $hash = hash('sha256', $event->receipt_key . ':' . $connection->getDatabaseName() . ':' . $type . ':' . $id);
        $uuid = substr($hash, 0, 8) . '-' . substr($hash, 8, 4) . '-4' . substr($hash, 13, 3) . '-a' . substr($hash, 17, 3) . '-' . substr($hash, 20, 12);
        $connection->table('notifications')
            ->insertOrIgnore([
                'id' => $uuid,
                'type' => 'security.critical',
                'notifiable_type' => $type,
                'notifiable_id' => $id,
                'data' => json_encode([
                    'format' => 'filament',
                    'title' => 'Critical account security event',
                    'body' => $event->event_type,
                    'status' => 'danger',
                    'security_event_id' => $event->id,
                ], JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
    }
}
