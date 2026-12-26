<?php

declare(strict_types=1);

namespace Modules\CMS\Settings;

use Modules\Base\Settings\SettingDefinition;
use Modules\Base\Settings\Settings;
use Modules\CMS\Enums\FontEnum;
use Modules\CMS\Services\DraftMedia;
use Modules\CMS\Support\BackgroundPresets;
use Modules\CMS\Support\SafeUrl;
use Modules\CMS\Support\ThemePresets;
use Modules\CMS\Support\VisualControls;
use Modules\Filament\Rules\LocationPayload;

class WebsiteSettings extends Settings
{
    public bool $enabled = true;

    public string $title = '';

    public string $description = '';

    public string $logo_url = '';

    public string $dark_logo_url = '';

    public ?int $logo_height = 40;

    public ?int $logo_width = null;

    public string $logo_sizing = 'width_auto';

    public string $favicon_url = '';

    public bool $indexable = true;

    public string $surface = 'solid';

    public string $background_type = 'none';

    public string $background_preset = 'aurora';

    public string $background_image = '';

    public int $background_blur = 16;

    public float $glass_opacity = 0.90;

    public int $glass_blur = 12;

    public int $corner_radius = 16;

    public string $header_type = 'clean';

    public string $footer_type = 'regular';

    public string $contact_email = '';

    public string $contact_phone = '';

    public string $contact_address = '';

    public string $contact_url = '';

    public string $social_url = '';

    public string $timezone = 'UTC';

    public string $theme_preset = 'assurance';

    public string $mode = 'system';

    public string $primary_color = '#1d4ed8';

    public string $accent_color = '#0891b2';

    public string $body_font = 'inter';

    public string $heading_font = 'inter';

    public int $body_weight = 400;

    public int $heading_weight = 700;

    public int $body_size = 16;

    public int $heading_size = 56;

    public float $line_height = 1.6;

    public int $section_spacing = 72;

    public int $content_width = 1280;

    public int $border_width = 1;

    public int $animation_duration = 250;

    public string $animation_style = 'fade_up';

    public string $pagination_mode = 'infinite_scroll';

    public bool $enhanced_glass = true;

    public int $surface_elevation = 20;

    public bool $high_contrast_text = true;

    public array $location = [];

    public string $map_provider = 'openstreetmap';

    public int $map_zoom = 14;

    public int $map_height = 360;

    public bool $show_header = true;

    public bool $show_footer = true;

    public bool $mobile_navigation = true;

    public int $mobile_items = 4;

    public bool $mobile_labels = true;

    public bool $sticky_header = true;

    public array $header_buttons = [];

    public array $social_links = [];

    public string $footer_message = '';

    public string $seo_keywords = '';

    public ?int $reusable_header_id = null;

    public ?int $reusable_footer_id = null;

    public static function group(): string
    {
        return 'website';
    }

    public static function definitions(): array
    {
        $definitions = [];
        $options = [
            'surface' => ['solid', 'glass'],
            'background_type' => ['none', 'gradient', 'abstract', 'image'],
            'background_preset' => array_keys(BackgroundPresets::STYLES),
            'header_type' => ['clean', 'colored'],
            'footer_type' => ['regular', 'dual_tone'],
            'logo_sizing' => ['width_auto', 'height_auto'],
            'map_provider' => ['openstreetmap', 'google_maps', 'none'],
            'animation_style' => ['none', 'fade', 'fade_up', 'zoom', 'blur_reveal', 'slide_left', 'slide_right'],
            'pagination_mode' => ['infinite_scroll', 'buttons'],
            'mode' => ['light', 'dark', 'system'],
            'theme_preset' => array_keys(ThemePresets::PRESETS),
            'body_font' => array_keys(FontEnum::options()),
            'heading_font' => array_keys(FontEnum::options()),
            'body_weight' => [300, 400, 500, 600, 700, 800],
            'heading_weight' => [300, 400, 500, 600, 700, 800],
        ];

        foreach (static::properties() as $key => $property) {
            $definition = SettingDefinition::make($key)->label(__('cms::labels.website.' . $key));

            if (isset(VisualControls::RANGES[$key])) {
                [$min, $max] = VisualControls::RANGES[$key];
                $definition->min($min)->max($max)->rules(VisualControls::rules($key));
            } elseif (isset($options[$key])) {
                $definition->options(array_combine($options[$key], $options[$key]))->required();
            } elseif (in_array($key, ['primary_color', 'accent_color'], true)) {
                $definition->rules(['regex:/^#[0-9a-fA-F]{6}$/D']);
            } elseif ($key === 'location') {
                $definition->rules([new LocationPayload]);
            } elseif ($key === 'contact_email') {
                $definition->rules(['nullable', 'email'])->max(254);
            } elseif ($key === 'timezone') {
                $definition->rules(['required', 'timezone']);
            } elseif (in_array($key, ['reusable_header_id', 'reusable_footer_id'], true)) {
                $definition->rules(['nullable', 'integer', 'min:1']);
            } elseif ($key === 'logo_height') {
                $definition->rules(['nullable', 'integer', 'min:16', 'max:200']);
            } elseif ($key === 'logo_width') {
                $definition->rules(['nullable', 'integer', 'min:32', 'max:400']);
            } elseif ($property->getType()?->getName() === 'string') {
                $definition->max(in_array($key, ['description', 'footer_message', 'contact_address'], true) ? 2000 : 2048);
            }
            $definitions[] = $definition;
        }

        return $definitions;
    }

    public function fill(array $values): static
    {
        foreach (['reusable_header_id', 'reusable_footer_id', 'logo_height', 'logo_width'] as $key) {
            if (array_key_exists($key, $values) && ($values[$key] === '' || $values[$key] === 0 || $values[$key] === '0')) {
                $values[$key] = null;
            }
        }

        $sizing = $values['logo_sizing'] ?? $this->logo_sizing;
        if ($sizing === 'height_auto') {
            $values['logo_height'] = null;
        } elseif ($sizing === 'width_auto') {
            $values['logo_width'] = null;
        }

        foreach (['logo_url', 'favicon_url', 'background_image'] as $key) {
            if (array_key_exists($key, $values) && is_array($values[$key])) {
                $values[$key] = app(DraftMedia::class)->path($values[$key]) ?? '';
            }
        }

        return parent::fill($values);
    }

    protected function validatedValues(): array
    {
        validator($this->toArray(), [
            'header_buttons' => 'array|max:4',
            'header_buttons.*.label' => 'required|string|max:80',
            'header_buttons.*.url' => [
                'required',
                'string',
                'max:2048',
                function ($attribute, $value, $fail): void {
                    if (SafeUrl::resolve($value) === '#' && $value !== '#') {
                        $fail(__('cms::labels.website.invalid_url'));
                    }
                },
            ],
            'social_links' => 'array|max:10',
            'social_links.*.label' => 'required|string|max:80',
            'social_links.*.url' => 'required|url:https|max:2048',
        ])->validate();

        return parent::validatedValues();
    }
}
