<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Fixtures;

use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Livewire\Component;
use Modules\Filament\Forms\Components\OpenStreetMapPicker;
use Modules\Filament\Forms\Components\TakePicture;
use Modules\Filament\Forms\Components\ThemePicker;

/**
 * @property-read Schema $form
 */
class InfrastructureForm extends Component implements HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(['theme' => 'professional_blue']);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            OpenStreetMapPicker::make('location')->context('test'),
            TakePicture::make('picture'),
            ThemePicker::make('theme'),
        ])
            ->statePath('data');
    }

    public function render()
    {
        return view('filament-infrastructure::tests.form');
    }
}
