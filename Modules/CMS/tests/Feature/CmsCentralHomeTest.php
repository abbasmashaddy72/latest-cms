<?php

namespace Modules\CMS\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Modules\CMS\Models\Page;
use Tests\TestCase;

class CmsCentralHomeTest extends TestCase
{
    /**
     * A basic test example.
     */
    public function test_central_home_uses_the_published_cms_page(): void
    {
        config([
            'tenancy.central_domains' => ['localhost'],
            'cms.enabled' => true,
            'activitylog.enabled' => false,
        ]);
        tenancy();
        $this->withoutVite();
        Artisan::call('migrate', ['--force' => true]);
        Page::create([
            'title' => 'Home',
            'slug' => 'home',
            'is_front_page' => true,
            'status' => 'Published',
        ]);
        $response = $this->get('/');
        $response->assertOk()->assertSee('id="website-app"', false)->assertSee('id="website-payload"', false);
    }
}
