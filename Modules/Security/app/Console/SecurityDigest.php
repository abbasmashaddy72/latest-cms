<?php

declare(strict_types=1);

namespace Modules\Security\Console;

use Illuminate\Console\Command;
use Modules\Base\Contracts\ContextProvider;
use Modules\Security\Services\SecurityAccess;
use Modules\Security\Services\SecurityRecorder;

class SecurityDigest extends Command
{
    protected $signature = 'security:digest {--dry-run}';

    protected $description = 'Review or deliver an opt-in scoped informational security digest';

    public function handle(): int
    {
        if (config('security.informational_delivery') === 'Off') {
            $this->line('Informational security delivery is Off.');

            return self::SUCCESS;
        }

        if (config('security.informational_delivery') !== 'Digest' || ! app(SecurityAccess::class)->allows('view_security_events')) {
            return self::FAILURE;
        }
        $count = app(SecurityAccess::class)
            ->query()
            ->where('severity', 'info')
            ->where('event_type', '!=', 'security.digest')
            ->where('created_at', '>=', now()->subDay())
            ->count();
        $this->line('Authorized informational events: ' . $count);

        if (! $this->option('dry-run') && $count) {
            $context = app(ContextProvider::class)->current();
            $receipt = 'digest:' . hash('sha256', ($context->tenantId ?? 'central') . ':' . $context->actor->guard . ':' . $context->actor->id . ':' . now()->toDateString());
            app(SecurityRecorder::class)->record('security.digest', ['event_count' => $count], $receipt);
        }

        return self::SUCCESS;
    }
}
