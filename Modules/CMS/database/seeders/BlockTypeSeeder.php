<?php

declare(strict_types=1);

namespace Modules\CMS\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\CMS\Models\BlockType;
use Modules\CMS\Services\BlockCatalog;

class BlockTypeSeeder extends Seeder
{
    public function run(): void
    {
        foreach (app(BlockCatalog::class)->definitions() as $definition) {
            $type = BlockType::withTrashed()->firstOrNew(['block_name' => $definition['block_name']]);

            if ($type->exists) {
                unset($definition['is_active'], $definition['name'], $definition['description']);
            }
            $type->fill(array_intersect_key($definition, array_flip($type->getFillable())))->save();
        }
    }
}
