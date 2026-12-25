<?php

declare(strict_types=1);

namespace Modules\Filament\Forms\Components;

use Filament\Forms\Components\Field;
use Illuminate\Validation\Rule;
use Modules\Filament\Themes\ThemeRegistry;

class ThemePicker extends Field
{
    protected string $view = 'filament-infrastructure::forms.components.theme-picker';

    protected function setUp(): void
    {
        parent::setUp();

        $this->rules([
            'nullable',
            Rule::in(array_keys(app(ThemeRegistry::class)->all())),
        ]);
    }

    public function getThemes(): array
    {
        return array_diff_key(app(ThemeRegistry::class)->all(), ['dark' => true, 'default' => true]);
    }
}
