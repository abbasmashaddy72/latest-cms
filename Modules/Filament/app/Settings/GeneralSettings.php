<?php

declare(strict_types=1);

namespace Modules\Filament\Settings;

use Modules\Base\Settings\SettingDefinition;
use Modules\Base\Settings\Settings;
use Modules\Base\Settings\SettingsScope;

class GeneralSettings extends Settings
{
    public string $company_display_name = 'Heartlink Cardiac Centre';

    public static function group(): string
    {
        return 'general';
    }

    public static function scope(): SettingsScope
    {
        return SettingsScope::Central;
    }

    public static function definitions(): array
    {
        return [
            SettingDefinition::make('company_display_name')
                ->label('Site / Organization name')
                ->max(150),
        ];
    }
}
