<?php

declare(strict_types=1);

namespace Modules\CMS\Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Modules\Base\Support\PrivateStorage;
use Modules\CMS\Services\DraftMedia;
use Modules\CMS\Tests\Concerns\WebsiteTestCase;

class DraftMediaSecurityTest extends WebsiteTestCase
{
    public function test_draft_image_url_is_actor_bound_and_cannot_be_replayed_as_a_guest(): void
    {
        Storage::fake(PrivateStorage::disk());
        $path = app(DraftMedia::class)->prefix() . '/example.png';
        Storage::disk(PrivateStorage::disk())->put($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a5e0AAAAASUVORK5CYII='));
        $url = app(DraftMedia::class)->url($path, true);
        $this->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        auth('web')->logout();
        $this->get($url)->assertNotFound();
    }

    public function test_another_context_and_path_traversal_cannot_be_minted(): void
    {
        self::assertNull(app(DraftMedia::class)->path('../private.env'));
        self::assertNull(app(DraftMedia::class)->path('website/uploads/another-context/file.png'));
    }
}
