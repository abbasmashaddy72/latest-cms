<?php

declare(strict_types=1);

namespace Modules\Filament\Settings;

use Illuminate\Validation\Rule;
use Modules\Base\Settings\SettingDefinition;
use Modules\Base\Settings\Settings;
use Modules\Base\Settings\SettingsScope;

class LocalizationSettings extends Settings
{
    public string $timezone = 'Asia/Kolkata';

    public string $locale = 'en';

    public array $locales = ['en'];

    public string $date_format = 'd M Y';

    public string $date_time_format = 'd M Y h:i A';

    public string $time_format = 'h:i A';

    public static function supportedLocaleOptions(): array
    {
        $supported = config('laravellocalization.supportedLocales', ['en' => ['name' => 'English', 'native' => 'English']]);
        $options = [];

        foreach ($supported as $key => $details) {
            $native = $details['native'] ?? $details['name'] ?? $key;
            $name = $details['name'] ?? $native;
            $options[$key] = $native === $name ? $name . ' (' . $key . ')' : $native . ' — ' . $name . ' (' . $key . ')';
        }

        return $options;
    }

    public static function group(): string
    {
        return 'localization';
    }

    public static function scope(): SettingsScope
    {
        return SettingsScope::Central;
    }

    public static function definitions(): array
    {
        return [
            SettingDefinition::make('timezone')
                ->required()->options(array_combine(timezone_identifiers_list(), timezone_identifiers_list())),
            SettingDefinition::make('locales')
                ->rules([
                    'array',
                    'min:1',
                ]),
            SettingDefinition::make('locale')
                ->required()
                ->options(self::supportedLocaleOptions()),
            SettingDefinition::make('date_format')
                ->required()
                ->options([
                    'd M Y' => '04 Oct 2026',
                    'd/m/Y' => '04/10/2026',
                    'm/d/Y' => '10/04/2026',
                    'Y-m-d' => '2026-10-04',
                ]),
            SettingDefinition::make('date_time_format')
                ->required()
                ->options([
                    'd M Y h:i A' => '04 Oct 2026 02:30 PM',
                    'd/m/Y h:i A' => '04/10/2026 02:30 PM',
                    'm/d/Y h:i A' => '10/04/2026 02:30 PM',
                    'Y-m-d H:i' => '2026-10-04 14:30',
                    'd/m/Y H:i' => '04/10/2026 14:30',
                    'd M Y H:i' => '04 Oct 2026 14:30',
                ]),
            SettingDefinition::make('time_format')
                ->required()
                ->options([
                    'h:i A' => '02:30 PM',
                    'H:i' => '14:30',
                ]),
        ];
    }

    public function save(): void
    {
        $supported = array_keys(config('laravellocalization.supportedLocales', ['en' => []]));
        validator($this->toArray(true), [
            'locales' => ['required', 'array', 'min:1'],
            'locales.*' => ['required', 'string', 'distinct', Rule::in($supported)],
            'locale' => ['required', Rule::in($this->locales)],
        ])->validate();

        parent::save();
    }
}
