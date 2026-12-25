{{-- The active palette is server-rendered; Filament owns the light/dark class. --}}
<style>
    :root {
        @foreach ($palette as $shade => $channels)
        --primary-{{ $shade }}: {{ $channels }};
        @endforeach
    }
</style>
