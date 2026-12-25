<?php

declare(strict_types=1);

namespace Modules\Filament\Settings;

use Modules\Base\Settings\SettingDefinition;
use Modules\Base\Settings\Settings;
use Modules\Base\Settings\SettingsScope;

class BrandingSettings extends Settings
{
    public float $logo_height = 3.0;

    public float $logo_width = 12.0;

    public string $logo_sizing = 'height';

    public static function group(): string
    {
        return 'branding';
    }

    public static function scope(): SettingsScope
    {
        return SettingsScope::Central;
    }

    public static function definitions(): array
    {
        return [
            SettingDefinition::make('logo_height')->label('Logo height')->required()->min(1)->max(8)->suffix('rem'),
            SettingDefinition::make('logo_width')->label('Logo width')->required()->min(2)->max(24)->suffix('rem'),
            SettingDefinition::make('logo_sizing')->label('Logo sizing')->required()->options([
                'height' => 'Fixed height (width auto)',
                'width' => 'Fixed width (height auto)',
                'contain' => 'Fit within box',
            ])->description('Choose whether the logo scales by height, width, or fits inside both bounds.'),
        ];
    }
}
