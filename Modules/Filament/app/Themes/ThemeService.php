<?php

declare(strict_types=1);

namespace Modules\Filament\Themes;

use Filament\Facades\Filament;
use Modules\Base\Settings\SettingsContextResolver;
use Modules\Base\Settings\SettingsRepository;
use Modules\Base\Settings\SettingsScope;
use Modules\Filament\Settings\LookAndFeelSettings;

class ThemeService
{
    public function get(): array
    {
        if (! Filament::auth()->check()) {
            return [];
        }
        $user = Filament::auth()->user();

        if ($user->getTable() === 'users' && ($user->theme_preferences !== null || $user->look_and_feel !== null)) {
            return ($user->theme_preferences ?? []) + ['appearance' => $user->look_and_feel];
        }
        $rows = app(SettingsRepository::class)->load(app(SettingsContextResolver::class)->resolve(SettingsScope::Both), $this->group());

        return isset($rows['selection']) ? json_decode($rows['selection']['value'], true, 512, JSON_THROW_ON_ERROR) : [];
    }

    public function save(array $selection): void
    {
        $user = Filament::auth()->user();
        abort_unless($user, 403);

        if ($user->getTable() !== 'users') {
            app(SettingsRepository::class)
                ->save(app(SettingsContextResolver::class)->resolve(SettingsScope::Both), $this->group(), ['selection' => ['type' => 'json', 'value' => json_encode($selection, JSON_THROW_ON_ERROR)]]);

            return;
        }
        $user->forceFill([
            'theme_preferences' => array_diff_key($selection, ['appearance' => true]),
            'look_and_feel' => $selection['appearance'] ?? null,
        ])->save();
        app(SettingsRepository::class)
            ->save(app(SettingsContextResolver::class)->resolve(SettingsScope::Both), $this->group(), ['selection' => ['type' => 'json', 'value' => '[]']]);
    }

    public function appearance(): string
    {
        $default = app(LookAndFeelSettings::class)->appearance;
        $appearance = $this->get()['appearance'] ?? null;

        return app(ThemeRegistry::class)->resolveAppearance(filled($appearance) ? $appearance : $default);
    }

    public function assets(): array
    {
        return [
            ...app(ThemeRegistry::class)->assets($this->appearance()),
            'Modules/Filament/resources/js/scroll-fix.js',
            'Modules/Filament/resources/js/custom.js',
        ];
    }

    public function resolve(string $default): array
    {
        $selection = $this->get();
        $registry = app(ThemeRegistry::class);
        // 'default' was a retired palette option. Treat old personal selections
        // as inherited, and old platform defaults as Professional Blue.
        $default = isset($registry->all()[$default]) ? $default : 'professional_blue';
        $key = $selection['theme_key'] ?? null;
        $key = $key !== 'default' && isset($registry->all()[$key ?? '']) ? $key : $default;
        $theme = $registry->get($key);

        if (preg_match('/^#[0-9a-f]{6}$/iD', $selection['primary'] ?? '')) {
            $theme['primary'] = $selection['primary'];
        }

        if (in_array($selection['mode'] ?? null, ['light', 'dark', 'system'], true)) {
            $theme['mode'] = $selection['mode'];
        }

        $appearanceMode = $registry->appearances()[$this->appearance()]['mode'];

        // An appearance's preferred mode is only a default, never an override
        // of the personal mode selected on the Theme page.
        if ($appearanceMode !== 'system' && ! in_array($selection['mode'] ?? null, ['light', 'dark', 'system'], true)) {
            $theme['mode'] = $appearanceMode;
        }

        return $theme;
    }

    private function group(): string
    {
        $user = Filament::auth()->user();
        abort_unless($user, 403);

        return 'user_theme_' . hash('sha256', $user::class . ':' . $user->getAuthIdentifier());
    }
}
