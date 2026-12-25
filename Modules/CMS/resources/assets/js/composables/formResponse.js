export async function readFormResponse(response, t) {
    const isJson = response.headers.get('Content-Type')?.includes('application/json');
    const data = isJson ? await response.json().catch(() => null) : null;

    if (response.status === 201 && !response.redirected && typeof data?.message === 'string' && data.message.trim()) {
        return { saved: true, message: data.message };
    }

    const errors = response.status === 422 && data?.errors && typeof data.errors === 'object' ? data.errors : {};
    const message = {
        401: t('form_session_expired'),
        403: t('form_unavailable'),
        404: t('form_unavailable'),
        410: t('form_unavailable'),
        419: t('form_session_expired'),
        422: t('form_check_fields'),
        429: t('too_many_requests'),
    }[response.status];

    return { saved: false, errors, message: message ?? t('form_unconfirmed') };
}
