<?php

declare(strict_types=1);

namespace Modules\CMS\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Tenant\Services\ModuleManager;

class CMSDatabaseSeeder extends Seeder
{
    public function getSeeders(): array
    {
        if (tenancy()->initialized && ! app(ModuleManager::class)->isAvailable('cms')) {
            return [];
        }

        return [BlockTypeSeeder::class, tenancy()->initialized ? TenantWebsiteSeeder::class : CentralWebsiteSeeder::class];
    }

    public function run(): void
    {
        $this->call($this->getSeeders());
    }
}
