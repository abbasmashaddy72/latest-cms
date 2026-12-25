<?php

declare(strict_types=1);

namespace Modules\CMS\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Modules\CMS\Models\BlockType;
use Modules\CMS\Models\Page;
use Modules\CMS\Settings\WebsiteSettings;
use Modules\Tenant\Services\ModuleManager;

class TenantWebsiteSeeder extends Seeder
{
    public function run(): void
    {
        if (! tenancy()->initialized || ! app(ModuleManager::class)->isAvailable('cms') || Page::withTrashed()->exists()) {
            return;
        }
        Cache::lock('website-initialization:' . hash('sha256', (string) tenant('id')), 30)->block(10, function (): void {
            Page::query()
                ->getConnection()
                ->transaction(function (): void {
                    if (Page::withTrashed()->lockForUpdate()->exists()) {
                        return;
                    }
                    $tenant = tenant();
                    $settings = app(WebsiteSettings::class);
                    $defaults = [
                        'title' => (string) $tenant->company_name,
                        'contact_email' => (string) $tenant->company_email,
                        'contact_phone' => (string) $tenant->company_phone_no,
                    ];
                    $values = [];

                    foreach ($defaults as $key => $value) {
                        if ($settings->$key === '') {
                            $values[$key] = $value;
                        }
                    }

                    if ($values) {
                        $settings->fill($values)->save();
                    }
                    $page = Page::create([
                        'title' => ['en' => (string) $tenant->company_name],
                        'slug' => 'coming-soon',
                        'status' => 'published',
                        'is_front_page' => true,
                        'has_comments' => false,
                    ]);
                    $type = BlockType::where('block_name', 'rich-text')->firstOrFail();
                    $page->sections()->create([
                        'title' => ['en' => 'Coming Soon'],
                        'message' => ['en' => 'Our new website is taking shape. Please contact our team for assistance.'],
                        'background_type' => 'none',
                        'combination_type' => '1by1',
                        'is_active' => true,
                        'order' => 1,
                        'blocks' => [[
                            'schema_version' => 1,
                            'block_type_id' => $type->id,
                            'data_source' => 'manual',
                            'items_per_row' => 1,
                            'items' => [['description' => '<p>' . e($settings->description ?: 'Your insurance team, online soon.') . '</p>']],
                        ]],
                    ]);
                });
        });
    }
}
