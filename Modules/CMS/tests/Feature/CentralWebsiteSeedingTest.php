<?php

declare(strict_types=1);

namespace Modules\CMS\Tests\Feature;

use Modules\CMS\Database\Seeders\CMSDatabaseSeeder;
use Modules\CMS\Models\FormDefinition;
use Modules\CMS\Models\Menu;
use Modules\CMS\Models\Page;
use Modules\CMS\Tests\Concerns\WebsiteTestCase;

class CentralWebsiteSeedingTest extends WebsiteTestCase
{
    public function test_central_content_is_complete_idempotent_and_preserves_customizations(): void
    {
        $this->seed(CMSDatabaseSeeder::class);
        self::assertSame(6, Page::count());
        self::assertSame(1, FormDefinition::count());
        $home = Page::where('slug', 'home')->sole();
        $home->update(['title' => 'Our custom title']);
        $count = Menu::count();
        $this->seed(CMSDatabaseSeeder::class);
        self::assertSame('Our custom title', $home->fresh()->title);
        self::assertSame($count, Menu::count());

        foreach (['/', '/about', '/services', '/contact', '/privacy-policy', '/terms'] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee('id="website-app"', false)
                ->assertDontSee('filament/assets', false);
        }
    }
}
