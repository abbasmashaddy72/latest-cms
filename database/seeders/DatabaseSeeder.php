<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\CMS\Database\Seeders\CMSDatabaseSeeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            CMSDatabaseSeeder::class,
        ]);
    }
}
