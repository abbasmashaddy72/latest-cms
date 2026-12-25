<?php

declare(strict_types=1);

namespace Modules\CMS\Database\Seeders;

use Illuminate\Database\Seeder;

class CMSDatabaseSeeder extends Seeder
{
    public function getSeeders(): array
    {
        return [
            BlockTypeSeeder::class,
            HeartlinkWebsiteSeeder::class,
        ];
    }

    public function run(): void
    {
        $this->call($this->getSeeders());
    }
}
