<?php

declare(strict_types=1);

namespace Modules\Security\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Modules\Base\Contracts\AuditEmitter;
use Modules\Base\Contracts\ContextProvider;
use Modules\Base\DTOs\AuditRecord;
use Modules\Base\Settings\SettingsContextResolver;
use Modules\Base\Settings\SettingsScope;
use Modules\Security\Models\SecurityEvent;

class SecurityRetention
{
    public function preview(?string $tenant): array
    {
        $this->authorize($tenant);

        return [
            'eligible' => $this->eligible($tenant)->count(),
            'tenant' => $tenant,
            'protected' => 'Sensitive audit, critical events and impersonation history',
        ];
    }

    public function execute(?string $tenant, string $reason, int $limit): array
    {
        validator(compact('reason', 'limit'), ['reason' => 'required|string|min:15|max:1000', 'limit' => 'required|integer|min:1|max:2000'])->validate();
        $this->authorize($tenant);
        $database = (new SecurityEvent)->getConnection();
        $auditContext = app(SettingsContextResolver::class)->resolve(SettingsScope::Both);
        abort_if($database->transactionLevel() > 0 || app('db')->connection($auditContext->connection)->transactionLevel() > 0, 409, 'Retention requires a durable audit intent before deletion.');
        $context = app(ContextProvider::class)->current();
        $operation = (string) Str::uuid();
        $audit = app(AuditEmitter::class);
        $audit->emit(new AuditRecord('security', 'operational_prune_requested', $context, $operation . ':requested', [
            'tenant' => $tenant,
            'reason' => $reason,
            'limit' => $limit,
            'retention_days' => config('security.operational_retention_days'),
        ]));
        $deleted = $database->transaction(function () use ($tenant, $limit): int {
            $this->authorize($tenant);
            $ids = $this->eligible($tenant)
                ->orderBy('id')
                ->limit($limit)
                ->lockForUpdate()
                ->pluck('id')
                ->all();

            return $this->eligible($tenant)
                ->whereIn('id', $ids)
                ->toBase()
                ->delete();
        }, 3);
        $audit->emit(new AuditRecord('security', 'operational_prune_completed', $context, $operation . ':completed', ['tenant' => $tenant, 'deleted' => $deleted]));

        return compact('deleted', 'operation');
    }

    private function authorize(?string $tenant): void
    {
        $access = app(SecurityAccess::class);
        $current = app(ContextProvider::class)->current()->tenantId;
        abort_unless($access->allows('manage_security_retention'), 403);
        abort_unless($current === null ? $tenant === null || $access->allows('view_all_security_events') : $tenant === $current, 403);
        validator(['tenant' => $tenant], ['tenant' => 'nullable|string|max:191'])->validate();
        $days = config('security.operational_retention_days');
        abort_unless(is_int($days) && $days >= 30 && $days <= 3650, 409, 'Invalid operational retention configuration.');
    }

    private function eligible(?string $tenant): Builder
    {
        return SecurityEvent::query()
            ->where('tenant_key', $tenant)
            ->whereIn('event_type', ['firewall.rejected', 'upload.rejected', 'security.health'])
            ->whereIn('severity', ['debug', 'info', 'warning', 'error'])
            ->where('created_at', '<', now()->subDays(config('security.operational_retention_days')));
    }
}
