<?php

declare(strict_types=1);

namespace Modules\CMS\Filament\Forms\Components;

use Filament\Forms\Components\Field;
use Modules\CMS\Support\VisualControls;

class RangeSlider extends Field
{
    protected string $view = 'cms::filament.forms.range-slider';

    protected string $rangeKey;

    public function range(string $key): static
    {
        $this->rangeKey = $key;
        $this->default(VisualControls::RANGES[$key][2]);
        $this->rules(VisualControls::rules($key));
        $this->label(__('cms::labels.website.' . $key));
        $this->live(debounce: 250);

        return $this;
    }

    public function getRange(): array
    {
        return VisualControls::RANGES[$this->rangeKey];
    }
}
