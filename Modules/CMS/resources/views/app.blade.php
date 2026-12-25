<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ in_array(app()->getLocale(), ['ar', 'ur', 'fa', 'he'], true) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <title>{{ $seo['title'] }}</title>
    <meta name="description" content="{{ $seo['description'] }}" />
    <meta name="robots" content="{{ ($payload['preview'] ?? false) ? 'noindex,nofollow' : $seo['robots'] }}" />
    @if ($payload['site']['settings']['seo_keywords'] ?? false)
        <meta name="keywords" content="{{ $payload['site']['settings']['seo_keywords'] }}" />
    @endif
    <link rel="canonical" href="{{ $seo['canonical'] }}" />
    <meta property="og:title" content="{{ $seo['title'] }}" />
    <meta property="og:description" content="{{ $seo['description'] }}" />
    <meta property="og:locale" content="{{ app()->getLocale() }}" />
    <meta name="twitter:card" content="summary" />
    <meta name="twitter:title" content="{{ $seo['title'] }}" />
    <meta name="twitter:description" content="{{ $seo['description'] }}" />
    <meta property="og:type" content="{{ $seo['type'] }}" />
    <meta property="og:url" content="{{ $seo['canonical'] }}" />
    @if ($seo['image'])
        <meta property="og:image" content="{{ $seo['image'] }}"
        /><meta name="twitter:image" content="{{ $seo['image'] }}" />
    @endif
    @if ($payload['site']['favicon'])
        <link rel="icon" href="{{ $payload['site']['favicon'] }}" />
    @endif
    <link rel="preconnect" href="https://fonts.bunny.net" />
    <link rel="stylesheet" href="{{ $payload['site']['fonts_url'] }}" />
    <script type="application/ld+json">
        {!! $seo['schema'] !!}
    </script>
    @vite (['Modules/CMS/resources/assets/css/vue.css', 'Modules/CMS/resources/assets/js/vue-app.js'])
</head>
<body>
    <div id="website-app"></div>
    <script type="application/json" id="website-payload">
        {!! json_encode($payload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_THROW_ON_ERROR) !!}
    </script>
    @include ('cookie-consent::index')
    <noscript>{{ __('cms::labels.website.javascript_required') }}</noscript>
</body>
</html>
