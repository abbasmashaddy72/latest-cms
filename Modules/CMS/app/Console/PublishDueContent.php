<?php

declare(strict_types=1);

namespace Modules\CMS\Console;

use Illuminate\Console\Command;
use Modules\CMS\Jobs\PublishScheduledContent;
use Modules\CMS\Services\ContentLifecycle;
use Modules\Tenant\Enums\ProvisioningStatusEnum;
use Modules\Tenant\Models\Tenant;
use Modules\Tenant\Services\TenantContext;
use Throwable;

class PublishDueContent extends Command
{
    protected $signature = 'cms:publish-due {--tenant= : Only this tenant} {--after= : Resume after this tenant key} {--limit=100 : Maximum tenant contexts} {--all-tenants : Process every matching tenant in bounded chunks} {--queued : Queue bounded context work}';

    protected $description = 'Apply due publication schedules in their website context.';

    public function handle(TenantContext $context): int
    {
        if ($this->option('all-tenants') && ($this->option('tenant') || $this->option('after'))) {
            $this->error('The --all-tenants option cannot be combined with --tenant or --after.');

            return self::INVALID;
        }
        if ($this->option('queued')) {
            $tenant = $this->option('tenant');
            if ($tenant === '' || ($tenant && ! Tenant::query()->whereKey($tenant)->where('is_active', true)->where('provisioning_status', ProvisioningStatusEnum::Ready->value)->exists())) {
                return self::INVALID;
            }
            if (! $tenant && ! $this->option('after')) {
                PublishScheduledContent::dispatch();
            }
            PublishScheduledContent::dispatch(
                dispatchTenants: true,
                afterTenant: $this->option('after') ?: null,
                tenantIds: $tenant ? [(string) $tenant] : null,
                remaining: $this->option('all-tenants') ? null : max(1, min(1000, (int) $this->option('limit')))
            );

            return self::SUCCESS;
        }
        $failed = false;

        if (! $this->option('tenant') && ! $this->option('after')) {
            try {
                $result = $context->central(fn () => app(ContentLifecycle::class)->publishDue());
                $failed = $result['failed'] > 0 || $result['denied'] > 0;
            } catch (Throwable) {
                $this->error('Central publication failed; inspect CMS diagnostics.');
                $failed = true;
            }
        }
        $limit = max(1, min(1000, (int) $this->option('limit')));
        $query = Tenant::query()->where('is_active', true)->orderBy('id');

        if ($this->option('tenant')) {
            $query->whereKey((string) $this->option('tenant'));
        }

        if ($this->option('after')) {
            $query->where('id', '>', (string) $this->option('after'));
        }

        $processTenant = function (Tenant $tenant) use ($context, &$failed): void {
            try {
                $result = $context->run($tenant, fn () => app(ContentLifecycle::class)->publishDue());
                $this->line('Tenant ' . $tenant->getTenantKey() . ': ' . json_encode($result, JSON_THROW_ON_ERROR));
                $failed = $failed || $result['failed'] > 0 || $result['denied'] > 0;
            } catch (Throwable) {
                $this->error('Publication context failed for tenant ' . $tenant->getTenantKey());
                $failed = true;
            }
        };

        if ($this->option('all-tenants')) {
            $query->chunkById($limit, function ($tenants) use ($processTenant): void {
                foreach ($tenants as $tenant) {
                    $processTenant($tenant);
                }
            });
        } else {
            foreach ($query->limit($limit)->get() as $tenant) {
                $processTenant($tenant);
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
