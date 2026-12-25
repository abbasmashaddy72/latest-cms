(() => {
    const options = JSON.parse(document.currentScript.dataset.cookieConsentOptions);
    if (window.cookieConsent) {
        window.cookieConsent.refresh();
        return;
    }
    const accepted = () => document.cookie.split(';').some((part) => part.trim() === `${options.name}=1`);
    const hideCookieDialog = () => {
        for (const dialog of document.querySelectorAll('.js-cookie-consent')) dialog.style.display = 'none';
    };
    const refresh = () => {
        if (accepted()) hideCookieDialog();
    };
    const consentWithCookies = () => {
        const expires = new Date(Date.now() + options.lifetime * 86400000).toUTCString();
        let cookie = `${options.name}=1;expires=${expires};path=/`;
        if (options.domain) cookie += `;domain=${options.domain}`;
        if (options.secure) cookie += ';secure';
        if (options.sameSite) cookie += `;samesite=${options.sameSite}`;
        document.cookie = cookie;
        if (accepted()) {
            hideCookieDialog();
            window.dispatchEvent(new CustomEvent('cookie-consent:changed', { detail: { accepted: true } }));
        }
    };
    document.addEventListener('click', (event) => {
        if (event.target.closest('.js-cookie-consent-agree')) consentWithCookies();
    });
    document.addEventListener('livewire:navigated', refresh);
    window.addEventListener('focus', refresh);
    window.addEventListener('pageshow', refresh);
    window.cookieConsent = { accepted, consentWithCookies, hideCookieDialog, refresh };
    window.laravelCookieConsent = window.cookieConsent;
    refresh();
})();
