<?php

declare(strict_types=1);

namespace Modules\Filament\Settings;

use Modules\Base\Settings\SettingDefinition;
use Modules\Base\Settings\Settings;
use Modules\Base\Settings\SettingsScope;
use Modules\Filament\Themes\ThemeRegistry;

class LookAndFeelSettings extends Settings
{
    public string $appearance = 'sleek';

    public static function group(): string
    {
        return 'look_and_feel';
    }

    public static function scope(): SettingsScope
    {
        return SettingsScope::Central;
    }

    public static function definitions(): array
    {
        return [SettingDefinition::make('appearance')->label(__('filament-infrastructure::labels.look_appearance_label'))->required()->options(app(ThemeRegistry::class)->appearanceOptions())];
    }
}
