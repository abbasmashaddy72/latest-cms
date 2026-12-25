<x-filament::section :aside="true" :heading="__('iam::blade.browser_sessions.browser_section_title')" :description="__('iam::blade.browser_sessions.browser_section_description')">
    {{ $this->form }}
    <x-filament-actions::modals />
</x-filament::section>
