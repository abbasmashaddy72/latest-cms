<?php

declare(strict_types=1);

namespace Modules\CMS\Tests\Feature;

use Filament\Facades\Filament;
use Illuminate\Support\Facades\Artisan;
use Modules\Base\Payments\PaymentGateway;
use Modules\CMS\Models\BlockType;
use Modules\CMS\Models\Category;
use Modules\CMS\Models\Collection;
use Modules\CMS\Models\Page;
use Modules\CMS\Models\Post;
use Modules\CMS\Services\PublicWebsitePayload;
use Modules\CMS\Settings\WebsiteSettings;
use Modules\CMS\Support\SafeHtml;
use Modules\CMS\Support\SafeUrl;
use RuntimeException;
use Tests\TestCase;

class CmsWebsiteTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'tenancy.central_domains' => [
                'localhost',
                'insure360.test',
            ],
            'activitylog.enabled' => false,
            'cms.enabled' => true,
        ]);
        tenancy();
        $this->withoutVite();
        self::assertSame(0, Artisan::call('migrate', ['--force' => true]));
        Page::create([
            'title' => 'Home',
            'slug' => 'home',
            'is_front_page' => true,
            'status' => 'Published',
        ]);
    }

    public function test_home_route_renders_without_optional_hero_or_seo(): void
    {
        app(WebsiteSettings::class)
            ->fill([
                'title' => 'Client Website',
                'description' => 'Our services',
            ])->save();
        $response = $this->get('/')
            ->assertOk()
            ->assertSee('Client Website')
            ->assertSee('Our services')
            ->assertSee('id="website-app"', false)
            ->assertSee('id="website-payload"', false);
        $directory = storage_path('framework/testing');

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }
        file_put_contents($directory . '/cms-home.html', $response->getContent());
        self::assertSame('welcome', app('router')->getRoutes()->match(request()->create('/'))->getName());
    }

    public function test_website_and_panel_share_consent_and_accept_existing_plaintext_cookies(): void
    {
        config(['cookie-consent.enabled' => true]);
        foreach (Filament::getPanels() as $panel) {
            self::assertTrue($panel->hasPlugin('filament-infrastructure'), $panel->getId());
        }
        $website = $this->get('/')->assertOk()->assertSee('js-cookie-consent-agree', false);
        $panel = $this->get('/cadmin/login')->assertOk()->assertSee('js-cookie-consent-agree', false);
        self::assertSame(1, substr_count($website->getContent(), 'class="js-cookie-consent cookie-consent'));
        self::assertSame(1, substr_count($panel->getContent(), 'class="js-cookie-consent cookie-consent'));
        self::assertStringContainsString('fi-btn', $panel->getContent());
        self::assertStringNotContainsString('fi-btn', $website->getContent());
        $directory = storage_path('framework/testing');
        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }
        file_put_contents($directory . '/cookie-consent-website.html', $website->getContent());
        file_put_contents($directory . '/cookie-consent-panel.html', $panel->getContent());
        $cookie = config('cookie-consent.cookie_name');
        self::assertSame('laravel_cookie_consent', $cookie);
        $this->withUnencryptedCookie($cookie, '1');
        $this->get('/')->assertOk()->assertDontSee('js-cookie-consent-agree', false);
        $this->get('/cadmin/login')->assertOk()->assertDontSee('js-cookie-consent-agree', false);
        $this->withUnencryptedCookie($cookie, 'invalid');
        $this->get('/')->assertOk()->assertSee('js-cookie-consent-agree', false);
    }

    public function test_cookie_consent_can_be_disabled_for_website_and_panel_together(): void
    {
        config(['cookie-consent.enabled' => false]);
        $this->get('/')->assertOk()->assertDontSee('js-cookie-consent-agree', false);
        $this->get('/cadmin/login')->assertOk()->assertDontSee('js-cookie-consent-agree', false);
    }

    public function test_client_side_navigation_returns_a_compact_public_json_payload(): void
    {
        $this->withHeaders([
            'Accept' => 'application/vnd.insure360.cms+json',
            'X-CMS-Navigation' => '1',
        ])->get('/')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('payload.page.title', 'Home')
            ->assertJsonStructure(['payload' => ['site', 'page'], 'meta' => ['title', 'description', 'canonical', 'robots']]);
    }

    public function test_drafts_remain_private_when_another_record_is_published(): void
    {
        Page::create([
            'title' => 'Draft',
            'slug' => 'draft',
            'status' => 'Draft',
        ]);
        $this->get('/draft')->assertNotFound();
        $this->get('/draft?preview=1')->assertNotFound();
    }

    public function test_public_content_does_not_resolve_an_unavailable_payment_adapter(): void
    {
        app()->bind(PaymentGateway::class, fn () => throw new RuntimeException('Payment is unavailable.'));
        config(['payment.enabled' => false]);
        $this->get('/')->assertOk()->assertSee('id="website-app"', false);
    }

    public function test_category_and_post_routes_bind_their_actual_models(): void
    {
        $category = Category::create([
            'title' => 'Advice',
            'slug' => 'advice',
            'status' => 'Published',
        ]);
        Post::create([
            'category_id' => $category->id,
            'title' => 'Helpful article',
            'slug' => 'helpful-article',
            'status' => 'Published',
        ]);
        $this->get('/category/advice')->assertOk()->assertSee('Helpful article');
        $this->get('/post/helpful-article')->assertOk()->assertSee('Helpful article');
    }

    public function test_public_content_cannot_inject_scripts_or_unsafe_links(): void
    {
        self::assertSame('#', SafeUrl::resolve('javascript:alert(1)'));
        self::assertSame('#', SafeUrl::resolve('//hostile.example'));
        self::assertSame('/contact', SafeUrl::resolve('/contact'));
        $clean = SafeHtml::clean('<p onclick="alert(1)">Hello<script>alert(1)</script><a href="javascript:alert(2)">Link</a></p>');
        self::assertStringContainsString('Hello', $clean);
        self::assertStringNotContainsString('<script', $clean);
        self::assertStringNotContainsString('onclick', $clean);
        self::assertStringNotContainsString('javascript:', $clean);
    }

    public function test_unknown_blocks_are_ignored_and_types_are_loaded_in_one_query(): void
    {
        $type = BlockType::create([
            'name' => 'Paragraph',
            'block_name' => 'rich-text',
            'is_active' => true,
        ]);
        $item = Collection::create([
            'name' => 'Text',
            'block_type_id' => $type->id,
            'description' => 'Body',
            'is_active' => true,
        ]);
        $blocks = array_fill(0, 8, [
            'block_type_id' => $type->id,
            'collection_ids' => [$item->id],
        ]);
        $db = app('db')->connection();
        $db->enableQueryLog();
        $page = Page::where('slug', 'home')->firstOrFail();
        $page->sections()->create([
            'background_type' => 'none',
            'combination_type' => '1:1',
            'is_active' => true,
            'blocks' => $blocks,
        ]);
        $db->flushQueryLog();
        $payload = app(PublicWebsitePayload::class)->make($page->fresh(), 'page');
        $queries = collect($db->getQueryLog())->filter(fn ($query) => str_contains($query['query'], 'block_types'));
        self::assertSame(1, $queries->count());
        self::assertCount(8, $payload['page']['sections'][0]['blocks']);
        self::assertSame('1:1', $payload['page']['sections'][0]['layout']);
        $type->update(['block_name' => '../../layouts.base-block']);
        self::assertSame([], app(PublicWebsitePayload::class)->make($page->fresh(), 'page')['page']['sections'][0]['blocks']);
    }

    public function test_website_can_be_disabled_without_exposing_drafts(): void
    {
        app(WebsiteSettings::class)->fill(['enabled' => false])->save();
        $this->get('/')->assertNotFound();
    }
}
