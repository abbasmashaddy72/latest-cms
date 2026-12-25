<?php

declare(strict_types=1);

namespace Modules\CMS\Enums;

use Filament\Support\Contracts\HasLabel;

enum BackgroundAbstractEnum: string implements HasLabel
{
    case Aura = 'aura';
    case Essence = 'essence';
    case Fusion = 'fusion';
    case Harmony = 'harmony';
    case Metaphor = 'metaphor';
    case Nexus = 'nexus';
    case Paradigm = 'paradigm';
    case Spectrum = 'spectrum';
    case Synthesis = 'synthesis';
    case Electric = 'electric';
    case Circuit = 'circuit';
    case Mesh = 'mesh';
    case Nebula = 'nebula';
    case Wave = 'wave';
    case Topography = 'topography';

    public function getLabel(): string
    {
        return __("cms::enum_labels.background_abstract_enum.{$this->value}");
    }
}
