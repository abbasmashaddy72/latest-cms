@php
    $diagnosticConfig = app(\Modules\Filament\Diagnostics\BrowserDiagnostics::class)->configuration();

    if (isset($module) && $diagnosticConfig['module'] === 'application') {
        $diagnosticConfig['module'] = $module;
    }
@endphp
<script>
    window.Insure360DiagnosticConfig = {{ \Illuminate\Support\Js::from($diagnosticConfig) }};
    @if ($diagnosticConfig['active'])
    {!! file_get_contents(module_path('Filament', 'resources/assets/diagnostics.js')) !!};
    @endif
</script>
