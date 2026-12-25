@once
    @php
        $cookieConsentConfig = config('cookie-consent');
        $pluginConfig = $cookieConsentConfig;
        $cookieOptions = [
            'name' => $cookieConsentConfig['cookie_name'],
            'lifetime' => $cookieConsentConfig['cookie_lifetime'],
            'domain' => config('session.domain'),
            'secure' => (bool) config('session.secure'),
            'sameSite' => config('session.same_site'),
        ];
    @endphp
    @if ($cookieConsentConfig['enabled'] && request()->cookie($cookieConsentConfig['cookie_name']) !== '1')
        @include ('cookie-consent::dialogContents')
        <script data-cookie-consent-options="{{ json_encode($cookieOptions, JSON_THROW_ON_ERROR) }}">
            {!! file_get_contents(module_path('Filament', 'resources/assets/cookie-consent.js')) !!};
        </script>
    @endif
@endonce
