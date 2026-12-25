<?php

declare(strict_types=1);

namespace Modules\CMS\Database\Seeders;

use Illuminate\Database\Seeder;

class WebsiteDefaultsSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(tenancy()->initialized ? TenantWebsiteSeeder::class : CentralWebsiteSeeder::class);
    }
}
