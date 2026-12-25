<?php

declare(strict_types=1);

namespace Modules\Filament\View\Components;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class LocationMap extends Component
{
    public function __construct(public array $locations = [], public int $height = 208) {}

    public function render(): View
    {
        return view('filament-infrastructure::components.location-map');
    }
}
