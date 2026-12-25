<?php

declare(strict_types=1);

namespace Modules\Filament\Settings;

use Modules\Base\Settings\SettingDefinition;
use Modules\Base\Settings\Settings;
use Modules\Base\Settings\SettingsScope;
use Modules\Filament\Themes\ThemeRegistry;

class ThemeSettings extends Settings
{
    public string $theme_key = 'professional_blue';

    public static function group(): string
    {
        return 'theme';
    }

    public static function scope(): SettingsScope
    {
        return SettingsScope::Central;
    }

    public static function definitions(): array
    {
        return [
            SettingDefinition::make('theme_key')
                ->label('Color palette')
                ->required()
                ->options(collect(app(ThemeRegistry::class)->all())
                    ->except('dark', 'default')
                    ->mapWithKeys(fn (array $theme, string $key): array => [$key => $theme['label']])
                    ->all()),
        ];
    }
}
