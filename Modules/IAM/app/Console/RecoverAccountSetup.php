<?php

declare(strict_types=1);

namespace Modules\IAM\Console;

use Illuminate\Auth\SessionGuard;
use Illuminate\Console\Command;
use Modules\IAM\Jobs\DeliverAccountSetup;
use Modules\IAM\Models\AccountSetupIntent;
use Modules\IAM\Models\TenantUser;
use Modules\IAM\Services\AccountSetupDelivery;
use Modules\Tenant\Enums\ProvisioningStatusEnum;
use Modules\Tenant\Models\Tenant;
use Modules\Base\Contracts\ModuleAccess;
use Modules\Tenant\Services\TenantContext;

class RecoverAccountSetup extends Command
{
    protected $signature = 'iam:recover-account-setup {--tenant= : Restrict to one active tenant} {--dispatch : Queue pending intents and review expired transmissions} {--resend= : Reviewed intent to supersede} {--actor= : Current tenant operator ID for resend} {--reason=} {--limit=100}';

    protected $description = 'Inspect durable account setup delivery; ambiguous transport outcomes require an authorized resend.';

    public function handle(TenantContext $context, AccountSetupDelivery $service): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT);
        abort_unless($limit !== false && $limit >= 1 && $limit <= 500, 422);
        abort_unless(! $this->option('resend') || $this->option('tenant'), 422);
        Tenant::where('is_active', true)
            ->where('provisioning_status', ProvisioningStatusEnum::Ready->value)
            ->when($this->option('tenant'), fn ($q) => $q->whereKey($this->option('tenant')))
            ->eachById(function (Tenant $tenant) use ($context, $service, $limit): void {
                $context->run($tenant, function () use ($service, $limit): void {
                    if (! app(ModuleAccess::class)->decide('iam')->allowed()) {
                        return;
                    }

                    if ($this->option('resend')) {
                        /** @var SessionGuard $guard */
                        $guard = auth('tenant');
                        $prior = $guard->user();

                        try {
                            $actor = TenantUser::whereKey($this->option('actor'))->where('is_active', true)->firstOrFail();
                            $guard->setUser($actor);
                            $service->resend((string) $this->option('resend'), (string) $this->option('reason'), $actor);
                        } finally {
                            $guard->forgetUser();

                            if ($prior) {
                                $guard->setUser($prior);
                            }
                        }
                    }
                    $rows = AccountSetupIntent::where('status', 'pending')
                        ->orWhere(fn ($q) => $q->where('status', 'transmitting')->where('claimed_until', '<=', now()))
                        ->limit($limit)
                        ->get();
                    $this->line('Account setup recovery candidates: ' . $rows->count());

                    if ($this->option('dispatch')) {
                        foreach ($rows as $item) {
                            DeliverAccountSetup::dispatch((string) $item->id);
                        }
                    }
                });
            });

        return self::SUCCESS;
    }
}
