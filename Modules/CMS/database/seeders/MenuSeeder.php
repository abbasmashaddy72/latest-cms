<?php

namespace Modules\CMS\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\CMS\Models\Menu;

class MenuSeeder extends Seeder
{
    public function run()
    {
        $menus = [
            [
                'name' => ['en' => 'Home'],
                'url' => '/',
                'is_external' => false,
                'type' => 'header',
                'icon' => null,
                'order' => 1,
                'is_active' => true,
                'parent_id' => null,
            ],
            [
                'name' => ['en' => 'About Us'],
                'url' => '/about-us',
                'is_external' => false,
                'type' => 'header',
                'icon' => null,
                'order' => 2,
                'is_active' => true,
                'parent_id' => null,
            ],
            [
                'name' => ['en' => 'Contact Us'],
                'url' => '/contact-us',
                'is_external' => false,
                'type' => 'header',
                'icon' => null,
                'order' => 4,
                'is_active' => true,
                'parent_id' => null,
            ],
            [
                'name' => ['en' => 'Get Started'],
                'url' => '/get-started',
                'is_external' => false,
                'type' => 'header_buttons',
                'icon' => null,
                'order' => 1,
                'is_active' => true,
                'parent_id' => null,
            ],
            [
                'name' => ['en' => 'Privacy Policy'],
                'url' => '/privacy-policy',
                'is_external' => false,
                'type' => 'footer_primary',
                'icon' => null,
                'order' => 1,
                'is_active' => true,
                'parent_id' => null,
            ],
            [
                'name' => ['en' => 'Terms of Service'],
                'url' => '/terms-of-service',
                'is_external' => false,
                'type' => 'footer_secondary',
                'icon' => null,
                'order' => 2,
                'is_active' => true,
                'parent_id' => null,
            ],
        ];

        foreach ($menus as $menuData) {
            $exists = Menu::withTrashed()->where('type', $menuData['type'])->where('url->en', $menuData['url'])->exists();

            if (! $exists) {
                Menu::create($menuData);
            }
        }
        $this->command?->info('Menus and corresponding pages seeded successfully.');
    }
}
