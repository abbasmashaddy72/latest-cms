<?php

declare(strict_types=1);

namespace Modules\IAM\Database\Seeders;

use Illuminate\Database\Seeder;

class IAMDatabaseSeeder extends Seeder
{
    public function getSeeders(): array
    {
        return [UserSeeder::class];
    }

    public function run(): void
    {
        $this->call($this->getSeeders());
    }
}
