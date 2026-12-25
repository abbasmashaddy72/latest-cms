<div
    role="region"
    aria-label="{{ trans('cookie-consent::cookie-consent.agree') }}"
    class="js-cookie-consent cookie-consent {{ $pluginConfig['position'] === 'start' ? 'sticky left-0 top-0' : 'fixed bottom-0 left-0' }} z-50 w-full border-t border-gray-200 bg-white p-4 text-gray-900 shadow md:p-6 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100">
    <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-4">
        <p>{{ trans('cookie-consent::cookie-consent.message') }}</p>
        <div class="flex flex-wrap items-center gap-3">
            @include ('cookie-consent::button',
                [
                    'buttonConfig' => $pluginConfig['consent_button'],
                    'buttonLabel' => trans('cookie-consent::cookie-consent.agree'),
                    'buttonClass' => 'js-cookie-consent-agree cookie-consent__agree',
                    'href' => null
                ])
            @if ($pluginConfig['privacy_policy_button']['enabled'])
                @include ('cookie-consent::button',
                    [
                        'buttonConfig' => $pluginConfig['privacy_policy_button'],
                        'buttonLabel' => trans('cookie-consent::cookie-consent.privacy_policy_button'),
                        'buttonClass' => 'cookie-consent__privacy',
                        'href' => url($pluginConfig['privacy_policy_button']['href'] ?? '/privacy-policy')
                    ])
            @endif
        </div>
    </div>
</div>
