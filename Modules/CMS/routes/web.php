<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\CMS\Http\Controllers\AssetController;
use Modules\CMS\Http\Controllers\CheckoutController;
use Modules\CMS\Http\Controllers\FormController;
use Modules\CMS\Http\Controllers\MediaController;
use Modules\CMS\Http\Controllers\PageController;
use Modules\CMS\Http\Controllers\ReferenceController;
use Modules\CMS\Http\Controllers\SitemapController;
use Modules\CMS\Http\Middleware\InitializeWebsiteContext;

Route::middleware([
    'web',
    InitializeWebsiteContext::class,
])
    ->group(function (): void {
        Route::get('/website-assets/{asset}', [AssetController::class, 'show'])->name('cms.asset')->middleware('throttle:120,1');
        Route::get('/website-forms/{form}/challenge', [FormController::class, 'challenge'])->name('cms.forms.challenge')->middleware('throttle:cms-form-challenges');
        Route::post('/website-forms/{form}', [FormController::class, 'submit'])->name('cms.forms.submit')->middleware('throttle:cms-form-submissions');
        Route::get('/cms-reference/{header}/{footer}/{surface}/{mode}', [ReferenceController::class, 'show'])
            ->where('header', 'clean|colored')
            ->where('footer', 'regular|dual_tone')
            ->where('surface', 'solid|glass')
            ->where('mode', 'light|dark')
            ->name('cms.reference');
        Route::get('/cms-media/{media}/{template}/{width}.{format}', [MediaController::class, 'rendition'])
            ->whereNumber('media')
            ->whereNumber('width')
            ->where('template', 'content|hero|card|square|background')
            ->where('format', 'jpg|png|webp|avif')
            ->middleware('throttle:120,1')
            ->name('cms.media.rendition');
        Route::get('/cms-media/{media}/{width}.webp', [MediaController::class, 'image'])
            ->whereNumber('media')->whereNumber('width')->middleware('throttle:120,1')->name('cms.media.image');
        Route::get('/cms-media/{media}/download', [MediaController::class, 'download'])
            ->whereNumber('media')->middleware('throttle:30,1')->name('cms.media.download');
        Route::get('/plans', [
            CheckoutController::class,
            'plans',
        ])
            ->name('cms.plans');
        Route::get('/robots.txt', [SitemapController::class, 'robots'])->name('cms.robots');
        Route::get('/sitemap-content/{type}/{page}.xml', [SitemapController::class, 'content'])
            ->where('type', 'pages|posts|categories')
            ->whereNumber('page')
            ->name('cms.sitemap.content');
        Route::get('/sitemap.xml', [
            SitemapController::class,
            'index',
        ])
            ->name('cms.sitemap');
        Route::get('/sitemap', [
            SitemapController::class,
            'pretty',
        ])
            ->name('cms.sitemap.pretty');
        Route::get('/cms-sections/{reusable:slug}', [PageController::class, 'reusableShow'])->name('cms.section.show');
        Route::get('/blogs', [
            PageController::class,
            'blogsShow',
        ])
            ->name('blogs.show');
        Route::get('/category/{category:slug}', [
            PageController::class,
            'categoryShow',
        ])
            ->name('category.show');
        Route::get('/post/{post:slug}', [
            PageController::class,
            'postShow',
        ])
            ->name('post.show');
        Route::get('/', [
            PageController::class,
            'index',
        ])
            ->name('welcome');
        Route::get('/{page:slug}', [
            PageController::class,
            'show',
        ])->where('page', '(?!central$|tenant$|cms$|insure360$|portal$|login$|docs$|api$|livewire$|storage$)[a-zA-Z0-9-]+')->name('page.show');
    });
