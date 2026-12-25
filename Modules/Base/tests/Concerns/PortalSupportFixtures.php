<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Concerns;

use Filament\Facades\Filament;
use Illuminate\Support\Facades\File;
use Modules\Portal\Providers\PortalServiceProvider;
use Modules\Portal\Services\ExternalPermissionCatalogue;
use Modules\Tenant\Models\Plan;
use Modules\Tenant\Services\ModuleManager;

trait PortalSupportFixtures
{
    use TenantTestFixtures {
        setUp as private phaseSetup;
        plan as private commercialPlan;
    }

    protected function setUp(): void
    {
        $this->phaseSetup();
        $statuses = json_decode(File::get(base_path('modules_statuses.json')), true, 512, JSON_THROW_ON_ERROR);
        $statuses['Portal'] = true;
        $path = database_path('portal-fixture-modules.json');
        File::put($path, json_encode($statuses, JSON_THROW_ON_ERROR));
        config(['modules.activators.file.statuses-file' => $path]);
        app()->register(PortalServiceProvider::class);
        $tenant = $this->phaseTenant('portal-support');
        tenancy()->initialize($tenant);
        app(ModuleManager::class)->refreshCurrentContext();
        app(ExternalPermissionCatalogue::class)->sync($tenant);
        Filament::setCurrentPanel(Filament::getPanel('customer'));
    }

    protected function plan(array $extra = []): Plan
    {
        return $this->commercialPlan([...$extra,
            'enabled_modules' => ['incore', 'support', 'hrm', 'comms', 'portal'],
        ]);
    }
}
