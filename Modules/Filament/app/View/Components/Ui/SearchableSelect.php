<?php

declare(strict_types=1);

namespace Modules\Filament\View\Components\Ui;

use Illuminate\View\Component;

class SearchableSelect extends Component
{
    public string $label;

    public array $options;

    public function __construct(string $label = 'Select', array $options = [])
    {
        $this->label = $label;
        $this->options = $options;
    }

    public function render()
    {
        return view('filament-infrastructure::components.ui.searchable-select');
    }
}
