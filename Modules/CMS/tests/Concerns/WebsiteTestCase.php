<?php

declare(strict_types=1);

namespace Modules\CMS\Tests\Concerns;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Modules\IAM\Models\CentralUser;
use Modules\Tenant\Permissions\CentralPermissionSynchronizer;
use Tests\Support\TestRecordSeeder;
use Tests\TestCase;

abstract class WebsiteTestCase extends TestCase
{
    use RefreshDatabase;

    protected CentralUser $editor;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'cms.enabled' => true,
            'activitylog.enabled' => false,
            'cache.default' => 'array',
            'tenancy.central_domains' => ['localhost'],
            'laravellocalization.supportedLocales' => ['en' => ['name' => 'English', 'native' => 'English'], 'fr' => ['name' => 'French', 'native' => 'Français']],
        ]);
        $this->withoutVite();
        Queue::fake();
        app(CentralPermissionSynchronizer::class)->sync();
        $this->editor = TestRecordSeeder::create(CentralUser::class, []);
        $this->editor->givePermissionTo(['create_page', 'update_page', 'view_page', 'view_any_page', 'manage_website_settings']);
        $this->actingAs($this->editor, 'web');
    }
}
