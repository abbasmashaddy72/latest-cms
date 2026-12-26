<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection as SupportCollection;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;
use Modules\Base\Models\SettingAsset;
use Modules\CMS\DTOs\BlockItem;
use Modules\CMS\Enums\FontEnum;
use Modules\CMS\Models\BlockType;
use Modules\CMS\Models\Collection;
use Modules\CMS\Models\FormDefinition;
use Modules\CMS\Models\Menu;
use Modules\CMS\Models\Page;
use Modules\CMS\Models\Post;
use Modules\CMS\Models\ReusableSection;
use Modules\CMS\Settings\WebsiteSettings;
use Modules\CMS\Support\BackgroundPresets;
use Modules\CMS\Support\SafeHtml;
use Modules\CMS\Support\SafeUrl;
use Modules\CMS\Support\ThemePresets;
use Modules\CMS\Support\VisualControls;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/** A whitelist-only wire contract consumed by both the public Vue app and its preview. */
class PublicWebsitePayload
{
    private bool $preview = false;

    public function make(Model $content, string $kind, array $extra = [], ?WebsiteSettings $settings = null, bool $preview = false, ?array $menuState = null): array
    {
        $settings ??= app(WebsiteSettings::class);
        $this->preview = $preview;
        $title = $settings->title ?: (false ? (string) (tenant()->name ?? '') : config('app.name'));
        $menus = Menu::query()
            ->where('is_active', true)
            ->whereNull('parent_id')
            ->with(['children' => fn ($query) => $query->where('is_active', true)->orderBy('order')])
            ->orderBy('order')
            ->limit(80)
            ->get();
        $branding = false ? tenant() : SettingAsset::branding();
        $logo = $branding?->getFirstMedia('light_logo');
        $site = [
            'title' => $title,
            'reference' => request()->routeIs('cms.reference'),
            'description' => $settings->description,
            'logo' => app(DraftMedia::class)->url($settings->logo_url, $preview) ?: $this->mediaUrl($logo),
            'dark_logo' => app(DraftMedia::class)->url($settings->dark_logo_url, $preview) ?: $this->mediaUrl($branding?->getFirstMedia('dark_logo')),
            'favicon' => app(DraftMedia::class)->url($settings->favicon_url, $preview) ?: $this->mediaUrl($branding?->getFirstMedia('favicon')),
            'home' => route('welcome'),
            'authenticated' => auth('web')->check(),
            'admin_url' => '/admin',
            'login_url' => '/admin/login',
            'locale' => app()->getLocale(),
            'locales' => collect(config('laravellocalization.supportedLocales', []))
                ->map(fn (array $item, string $code): array => [
                    'code' => $code,
                    'name' => $item['native'] ?? $item['name'] ?? $code,
                    'url' => LaravelLocalization::getLocalizedURL($code),
                ])->values()
                ->all(),
            'header' => in_array($settings->header_type, ['clean', 'colored'], true) ? $settings->header_type : 'clean',
            'footer' => in_array($settings->footer_type, ['regular', 'dual_tone'], true) ? $settings->footer_type : 'regular',
            'surface' => $settings->surface === 'glass' ? 'glass' : 'solid',
            'mode' => in_array($settings->mode, ['light', 'dark', 'system'], true) ? $settings->mode : 'light',
            'preset' => $settings->theme_preset,
            'palette' => ThemePresets::WEBFLOW_PALETTES[$settings->theme_preset]['colors'] ?? [$settings->primary_color, $settings->accent_color],
            'primary' => $settings->primary_color,
            'opacity' => VisualControls::value('glass_opacity', $settings->glass_opacity),
            'blur' => VisualControls::value('glass_blur', $settings->glass_blur),
            'radius' => VisualControls::value('corner_radius', $settings->corner_radius),
            'enhanced_glass' => (bool) $settings->enhanced_glass,
            'surface_elevation' => VisualControls::value('surface_elevation', $settings->surface_elevation),
            'high_contrast_text' => (bool) $settings->high_contrast_text,
            'body_font' => $this->fontFamily($settings->body_font),
            'settings' => array_diff_key(array_replace($settings->toArray(), collect(VisualControls::RANGES)
                ->filter(fn ($range, $key) => property_exists($settings, $key))
                ->map(fn ($range, $key) => VisualControls::value($key, $settings->$key))
                ->all()), array_flip(['logo_url', 'dark_logo_url', 'favicon_url', 'background_image'])),
            'reusable_header' => $this->reusable($settings->reusable_header_id),
            'reusable_footer' => $this->reusable($settings->reusable_footer_id),
            'background_image_url' => app(DraftMedia::class)->url($settings->background_image, $preview),
            'background_blur' => VisualControls::value('background_blur', $settings->background_blur),
            'background_styles' => BackgroundPresets::style($settings->background_preset),
            'fonts_url' => $this->fontsUrl($settings),
            'preview' => $preview,
            'translations' => array_replace(
                is_array($t1 = trans('cms::labels.website')) ? $t1 : [],
                is_array($t2 = trans('cms::actions.website')) ? $t2 : [],
                is_array($t3 = trans('cms::messages.website')) ? $t3 : [],
                is_array($t4 = trans('cms::navigations.website')) ? $t4 : [],
            ),
            'heading_font' => $this->fontFamily($settings->heading_font),
            'contact' => [
                'email' => $settings->contact_email,
                'phone' => $settings->contact_phone,
                'address' => $settings->contact_address,
                'link' => SafeUrl::resolve($settings->contact_url),
                'social' => SafeUrl::resolve($settings->social_url),
                'location' => $settings->location,
            ],
            'menus' => [
                'header' => $menus
                    ->filter(fn (Menu $m): bool => in_array($m->type->value, ['header', 'header_buttons'], true))
                    ->map(fn (Menu $m): array => $this->menu($m))
                    ->values()
                    ->all(),
                'footer' => $menus
                    ->filter(fn (Menu $m): bool => in_array($m->type->value, ['footer_primary', 'footer_secondary'], true))
                    ->map(fn (Menu $m): array => $this->menu($m))
                    ->values()
                    ->all(),
                'footer_primary' => $menus
                    ->filter(fn (Menu $m): bool => $m->type->value === 'footer_primary')
                    ->map(fn (Menu $m): array => $this->menu($m))
                    ->values()
                    ->all(),
                'footer_secondary' => $menus
                    ->filter(fn (Menu $m): bool => $m->type->value === 'footer_secondary')
                    ->map(fn (Menu $m): array => $this->menu($m))
                    ->values()
                    ->all(),
                'mobile' => $menus
                    ->filter(fn (Menu $m): bool => $m->type->value === 'header')
                    ->map(fn (Menu $m): array => $this->menu($m))
                    ->values()
                    ->all(),
            ],
            'admin_login' => null,
        ];

        if ($menuState !== null) {
            foreach (['header', 'footer', 'mobile'] as $position) {
                $site['menus'][$position] = $this->previewMenus($menuState, $position);
            }
        }
        $site['menus']['mobile'] = $site['menus']['mobile'] ?: $site['menus']['header'];

        return [
            'preview' => $preview,
            'site' => $site,
            'page' => [
                'kind' => $kind,
                'title' => (string) ($content->title ?? ''),
                'description' => $content instanceof Post
                    ? \Illuminate\Support\Str::limit(strip_tags((string) ($content->message ?: $content->description)), 220)
                    : ($content->hasAttribute('description') ? strip_tags((string) $content->description) : ''),
                'body_html' => $content instanceof Post
                    ? SafeHtml::clean((string) ($content->description ?? ''))
                    : SafeHtml::clean((string) ($content->hasAttribute('description') ? $content->description : '') . (string) ($content->hasAttribute('message') ? $content->message : '')),
                'image' => $content instanceof Post
                    ? ($this->mediaUrl($content->getFirstMedia('image')) ?: app(DraftMedia::class)->url($content->attachments['images'][0] ?? null, $this->preview))
                    : null,
                'category' => $content instanceof Post && $content->category ? (string) $content->category->title : null,
                'published_at' => $content instanceof Post ? ($content->published_at ?? $content->created_at)?->format('M d, Y') : null,
                'is_home' => $content instanceof Page && (bool) $content->is_front_page,
                'has_reels' => $content instanceof Page && (bool) $content->has_reels,
                'sections' => $this->sections($content->relationLoaded('sections') ? $content->sections : $content->sections()->with(['media', 'reusableSection'])->get()),
                'hero' => $content instanceof Page ? $this->hero($content) : null,
                'extra' => $extra,
                'attachments' => $content->hasAttribute('attachments') ? collect($content->attachments ?? [])
                    ->map(fn ($paths) => collect($paths)
                        ->map(fn ($path) => app(DraftMedia::class)->url($path, $this->preview))
                        ->filter()
                        ->values()
                        ->all())
                    ->all() : [],
            ],
        ];
    }

    public function fontsUrl(WebsiteSettings $settings): string
    {
        $families = [];

        foreach ([[$settings->body_font, $settings->body_weight], [$settings->heading_font, $settings->heading_weight]] as [$key, $weight]) {
            $font = FontEnum::tryFrom($key) ?? FontEnum::Inter;
            $families[$font->value][] = (int) $weight;
        }
        $parts = [];

        foreach ($families as $family => $weights) {
            $weights = array_unique($weights);
            sort($weights);
            $parts[] = $family . ':' . implode(',', $weights);
        }

        return 'https://fonts.bunny.net/css?family=' . implode('|', $parts) . '&display=swap';
    }

    private function menu(Menu $menu): array
    {
        return [
            'label' => (string) $menu->name,
            'url' => SafeUrl::resolve((string) $menu->url),
            'icon' => (string) ($menu->icon ?? ''),
            'external' => (bool) $menu->is_external,
            'children' => $menu->children->map(fn (Menu $child): array => [
                'label' => (string) $child->name,
                'url' => SafeUrl::resolve((string) $child->url),
                'icon' => (string) ($child->icon ?? ''),
                'external' => (bool) $child->is_external,
            ])->values()
                ->all(),
        ];
    }

    private function sections(SupportCollection $sections, bool $allowReusable = true): array
    {
        $result = [];

        foreach ($sections->where('is_active', true)->take(20) as $index => $section) {
            if ($section->reusable_section_id) {
                $reusable = $allowReusable ? $section->reusableSection : null;

                if ($reusable && ReusableSection::published()->whereKey($reusable->getKey())->exists()) {
                    array_push($result, ...$this->sections($reusable->sections()
                        ->with('media')
                        ->limit(20)
                        ->get(), false));
                }

                continue;
            }
            $image = $section->media->firstWhere('collection_name', 'background');
            $result[] = [
                'id' => 'section-' . ($section->getKey() ?? 'preview-' . $index),
                'title' => (string) $section->title,
                'description' => (string) $section->message,
                'background' => (string) $section->background_type,
                'color' => (string) $section->background_color,
                'appearance' => array_diff_key($section->appearance ?? [], ['background_image' => true]),
                'abstract' => $section->background_abstract?->value,
                'background_styles' => BackgroundPresets::style($section->background_abstract?->value),
                'background_image' => $section->background_type === 'image' ? (app(DraftMedia::class)->url($section->appearance['background_image'] ?? null, $this->preview) ?: $this->mediaUrl($image)) : null,
                'layout' => $section->combination_type?->value ?? '1by1',
                'blocks' => $this->blocks($section->blocks ?? []),
            ];
        }

        return $result;
    }

    private function blocks(array $blocks): array
    {
        $blocks = app(BlockSchema::class)->normalize($blocks);
        $types = BlockType::query()
            ->where('is_active', true)
            ->whereIn('id', array_column($blocks, 'block_type_id'))
            ->get()
            ->keyBy('id');
        $ids = collect($blocks)
            ->pluck('collection_ids')
            ->flatten()
            ->unique()
            ->all();
        $collections = Collection::query()
            ->where('is_active', true)
            ->whereIn('id', $ids)
            ->with('media')
            ->get()
            ->keyBy('id');
        $result = [];

        foreach ($blocks as $block) {
            if (! ($block['is_active'] ?? true)) {
                continue;
            }
            $type = $types->get($block['block_type_id']);
            $name = $type?->block_name;

            $definition = app(BlockCatalog::class)->definition($name);

            if (! $definition || $name !== 'form' && ! in_array($block['data_source'], $definition['sources'], true)) {
                continue;
            }

            if ($block['data_source'] === 'model') {
                if (! app(BlockCatalog::class)->modelAllowed($name)) {
                    continue;
                }
                $items = app(PublicBlockContent::class)->items($block['model_name'], $block);
            } elseif ($block['data_source'] === 'manual') {
                $items = collect($block['items'])
                    ->map(fn (array $data) => $this->localizedItem($data))
                    ->map(fn (array $data, $index) => new BlockItem($index + 1, (string) ($data['title'] ?? ''), (string) ($data['title'] ?? ''), (string) ($data['description'] ?? ''), (string) ($data['url'] ?? ''), collect(), (string) ($data['button_text'] ?? ''), (string) ($data['message'] ?? ''), (string) ($data['numeric_data'] ?? ''), (string) ($data['icon'] ?? $block['icon'] ?? ''), $data));
            } elseif ($block['data_source'] === 'collection_query') {
                $items = Collection::query()
                    ->where('is_active', true)
                    ->where('block_type_id', $type->getKey())
                    ->with('media')
                    ->orderBy($block['sort'], $block['direction'])
                    ->limit($block['limit'])
                    ->get();
            } else {
                $items = collect($block['collection_ids'])
                    ->map(fn ($id) => $collections->get($id))
                    ->filter(fn ($item) => $item && (int) $item->block_type_id === (int) $type->getKey())
                    ->values();
            }
            $presented = app(BlockPresentation::class)->items($items, $name);
            $form = $name === 'form' ? FormDefinition::query()->where('is_active', true)->find($block['form_id']) : null;
            $result[] = [
                'name' => $name,
                'columns' => $definition['has_items_per_row'] ? $block['items_per_row'] : 1,
                'alignment' => $definition['has_text_alignment'] ? $block['alignment'] : 'left',
                'ratio' => $definition['has_ratio'] ? $block['ratio'] : '16/9',
                'slides' => $definition['has_slides'] && $block['has_slides'],
                'icon' => $definition['has_icon'] ? $block['icon'] : null,
                'appearance' => $block['appearance'],
                'form' => $form ? app(FormSchema::class)->public($form, $this->preview) : null,
                'items' => $presented
                    ->map(function (object $item): array {
                        return [
                            'title' => $item->title,
                            'description' => $item->description,
                            'html' => $item->html,
                            'message' => $item->message,
                            'url' => $item->url,
                            'button' => $item->button_text,
                            'icon' => $item->icon,
                            'number' => $item->numeric_data,
                            'rating' => $item->rating,
                            'image' => app(DraftMedia::class)->url($item->uploads['image'] ?? null, $this->preview) ?: $this->mediaUrl($item->image),
                            'download' => app(DraftMedia::class)->url($item->uploads['document'] ?? null, $this->preview) ?: ($item->document ? route('cms.media.download', $item->document) : null),
                            'images' => array_merge($item->media->map(fn (Media $m): ?string => $this->mediaUrl($m))
                                ->filter()
                                ->values()
                                ->all(), collect($item->uploads['images'] ?? [])
                                ->map(fn ($path) => app(DraftMedia::class)->url($path, $this->preview))
                                ->filter()
                                ->values()
                                ->all()),
                            'video' => $item->video,
                            'map' => $item->map,
                        ];
                    })->values()
                    ->all(),
            ];
        }

        return $result;
    }

    private function hero(Page $page): ?array
    {
        $hero = $page->hero;

        if (! $hero) {
            return null;
        }
        $ids = array_slice((array) ($hero->collection_ids ?? []), 0, 5);
        $items = Collection::query()
            ->where('is_active', true)
            ->whereIn('id', $ids)
            ->with('media')
            ->get()
            ->keyBy('id');

        return [
            'type' => $hero->type?->value,
            'video' => app(BlockPresentation::class)->embed((string) $hero->video_url, 'video'),
            'alignment' => $hero->description_position?->value ?? 'left',
            'items' => collect($ids)
                ->map(function ($id) use ($items): ?array {
                    $item = $items->get($id);

                    if (! $item) {
                        return null;
                    }

                    return [
                        'title' => (string) $item->title,
                        'description' => strip_tags((string) $item->description),
                        'url' => SafeUrl::resolve((string) $item->url),
                        'button' => (string) $item->button_text,
                        'image' => $this->mediaUrl($item->getFirstMedia('image')),
                    ];
                })->filter()
                ->values()
                ->all(),
        ];
    }

    private function mediaUrl(?Media $media): ?string
    {
        return $media && str_starts_with((string) $media->mime_type, 'image/')
            ? app(SmartImage::class)->url($media, 960, 'content', 'webp') : null;
    }

    private function fontFamily(string $value): string
    {
        $font = FontEnum::tryFrom($value) ?? FontEnum::Inter;

        return str_replace('-', ' ', ucwords($font->value, '-'));
    }

    private function previewMenus(array $state, string $position): array
    {
        return collect($state)
            ->filter(fn ($menu) => ($menu['is_active'] ?? true) && match ($position) {
                'footer' => in_array($menu['type'] ?? '', ['footer_primary', 'footer_secondary'], true),
                default => in_array($menu['type'] ?? '', ['header', 'header_buttons'], true),
            })
            ->map(fn ($menu) => [
                'label' => (string) ($menu['name'] ?? ''),
                'url' => SafeUrl::resolve((string) ($menu['url'] ?? '')),
                'icon' => preg_match('/^ri-[a-z0-9-]+$/D', (string) ($menu['icon'] ?? '')) ? $menu['icon'] : '',
                'external' => (bool) ($menu['is_external'] ?? false),
                'children' => $this->previewMenus($menu['children'] ?? [], $position),
            ])->values()
            ->all();
    }

    private function reusable(?int $id): array
    {
        if (! $id || $id <= 0) {
            return [];
        }
        $content = ReusableSection::published()->find($id);

        return $content ? $this->sections($content->sections()->with('media')->get(), false) : [];
    }

    private function localizedItem(array $data): array
    {
        foreach (['title', 'description', 'message', 'button_text', 'url'] as $field) {
            if (is_array($data[$field] ?? null)) {
                $data[$field] = $data[$field][app()->getLocale()] ?? $data[$field][config('app.fallback_locale', 'en')] ?? reset($data[$field]) ?: '';
            }
        }

        return $data;
    }
}
