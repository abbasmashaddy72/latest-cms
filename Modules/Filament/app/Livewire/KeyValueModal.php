<?php

declare(strict_types=1);

namespace Modules\Filament\Livewire;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\Filament\Modals\ModalData;

class KeyValueModal extends Component
{
    #[Locked]
    public string $token = '';

    public function mount(string $token = ''): void
    {
        $this->token = $token;
    }

    #[On('open-statistics-detail')]
    public function open(string $token): void
    {
        $this->token = $token;
        $this->dispatch('open-modal', id: 'statistics-detail');
    }

    public function render(): View
    {
        $payload = $this->token === ''
            ? ['title' => '', 'data' => []]
            : app(ModalData::class)->resolve($this->token);

        return view('filament-infrastructure::modals.key-value', $payload);
    }
}
