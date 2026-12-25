<?php

declare(strict_types=1);

namespace Modules\Developer\Livewire;

use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class SecurityExplanation extends Component
{
    #[Locked]
    public int $findingId;

    public array $analysis = [];

    public function mount(int $findingId): void
    {
        $this->findingId = $findingId;
        app(\Modules\Developer\Services\SecurityExplanation::class)->explain($findingId);
    }

    public function hydrate(): void
    {
        app(\Modules\Developer\Services\SecurityExplanation::class)->explain($this->findingId);
    }

    public function analyze(): void
    {
        $this->analysis = app(\Modules\Developer\Services\SecurityExplanation::class)->analyze($this->findingId);
    }

    public function render(): View
    {
        return view('developer::security-explanation', ['finding' => app(\Modules\Developer\Services\SecurityExplanation::class)->explain($this->findingId)]);
    }
}
