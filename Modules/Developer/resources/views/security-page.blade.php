<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>{{ __('developer::blade.security_security_explanation') }}</title>
    @livewireStyles
</head>
<body>
    <livewire:developer.security-explanation :finding-id="$findingId" />
    @livewireScripts
</body>
</html>
