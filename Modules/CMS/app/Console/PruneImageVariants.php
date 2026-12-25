<?php

declare(strict_types=1);

namespace Modules\CMS\Console;

use Illuminate\Auth\SessionGuard;
use Illuminate\Console\Command;
use Modules\CMS\Services\MediaVariantRetention;
use Modules\Tenant\Models\Tenant;
use Modules\Tenant\Services\TenantContext;

class PruneImageVariants extends Command
{
    protected $signature = 'cms:prune-image-variants {--tenant= : Context tenant key; omit for central} {--actor= : Current authorized operator ID} {--apply : Delete eligible expired renditions} {--reason= : Required review reason for apply} {--limit=100}';

    protected $description = 'Preview or prune bounded CMS image cache entries in one authorized context.';

    public function handle(TenantContext $context): int
    {
        $run = function (): int {
            /** @var SessionGuard $guard */
            $guard = auth(tenancy()->initialized ? 'tenant' : 'web');
            $prior = $guard->user();

            try {
                $provider = config('auth.guards.' . (tenancy()->initialized ? 'tenant' : 'web') . '.provider');
                $class = config('auth.providers.' . $provider . '.model');
                $actor = $class::findOrFail($this->option('actor'));
                $guard->setUser($actor);
                $retention = app(MediaVariantRetention::class);
                if ($this->option('apply')) {
                    $input = validator(['limit' => $this->option('limit')], ['limit' => 'required|integer'])->validate();
                    $result = $retention->prune((string) $this->option('reason'), (int) $input['limit']);
                } else {
                    $result = $retention->preview();
                }
                $this->line(json_encode($result, JSON_THROW_ON_ERROR));

                return self::SUCCESS;
            } finally {
                $guard->forgetUser();

                if ($prior) {
                    $guard->setUser($prior);
                }
            }
        };

        return $this->option('tenant') ? $context->run(Tenant::findOrFail($this->option('tenant')), $run) : $context->central($run);
    }
}
