<div
    x-data="{
    dateTime: '',
    init() {
        this.updateDateTime();
    },
    updateDateTime() {
        const locale = '{{ app()->getLocale() }}';
        const timezone = '{{ config('app.timezone') }}';
        this.dateTime = new Date().toLocaleString(locale, {
            weekday: 'short',
            day: 'numeric',
            month: 'short',
            year: 'numeric',
            hour: 'numeric',
            minute: 'numeric',
            second: 'numeric',
            hour12: true,
            timeZone: timezone
        });
        setInterval(() => {
            this.dateTime = new Date().toLocaleString(locale, {
                weekday: 'short',
                day: 'numeric',
                month: 'short',
                year: 'numeric',
                hour: 'numeric',
                minute: 'numeric',
                second: 'numeric',
                hour12: true,
                timeZone: timezone
            });
        }, 1000);
    }
}"
    x-init="init()">
    <div class="mx-4 hidden w-full flex-col text-xs text-inherit lg:flex">
        <span class="font-semibold">{{ __('filament-infrastructure::blade.welcome') }}, {{ auth()->user()->name }}</span>
        <span x-text="dateTime"></span>
    </div>
</div>
