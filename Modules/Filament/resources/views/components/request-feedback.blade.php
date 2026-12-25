<section id="insure360-request-error" role="alert" aria-live="assertive" tabindex="-1" hidden>
    <div>
        <strong id="insure360-request-error-title"></strong>
        <p id="insure360-request-error-message"></p>
        <ol id="insure360-request-error-next-steps" class="list-decimal space-y-1 ps-5 text-sm" hidden>
            <li>Check the affected record or list in another tab to see whether your change was saved.</li>
            <li>If it was saved, dismiss this message. If it was not, refresh and review the form before trying again.</li>
            <li>If the problem continues, report it with the request reference below.</li>
        </ol>
        <p id="insure360-request-error-reference" class="text-xs break-all"></p>
        <div class="insure360-request-error-actions">
            <button type="button" id="insure360-request-error-refresh">Refresh page</button>
            <button type="button" id="insure360-request-error-dismiss">Dismiss</button>
            @if (app()->isLocal())
                <a id="insure360-request-error-debug" hidden target="_blank">Open error page</a>
                <button type="button" id="insure360-request-error-copy" hidden>Copy error link</button>
                <span id="insure360-request-error-copy-result" role="status" class="text-xs"></span>
            @endif
            @if (\Illuminate\Support\Facades\Route::has('support.report-issue'))
                <form id="insure360-request-error-report" method="post" action="{{ app(\Modules\Support\Services\ApplicationErrorContext::class)->reportUrl() }}">
                    @csrf
                    <input type="hidden" name="error_code" value="500" />
                    <input type="hidden" name="path" value="/" />
                    <input type="hidden" name="request_id" value="" />
                    <input type="hidden" name="local_error_id" value="" />
                    <input type="hidden" name="error_context" value="" />
                    <input type="hidden" name="submission_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}" />
                    <button type="submit">Report this problem</button>
                </form>
            @endif
        </div>
    </div>
</section>
<style>
    #insure360-request-error:not([hidden]) {
        position: fixed;
        inset: 1rem 1rem auto;
        z-index: 10000;
        display: flex;
        justify-content: center;
        pointer-events: none;
    }
    #insure360-request-error > div {
        width: min(42rem, 100%);
        border: 1px solid #f59e0b;
        border-radius: 0.75rem;
        padding: 1rem;
        background: #fffbeb;
        color: #1f2937;
        box-shadow: 0 8px 28px #0f172a33;
        pointer-events: auto;
        max-height: 90vh;
        overflow-y: auto;
    }
    #insure360-request-error p {
        margin: 0.4rem 0 0.75rem;
    }
    .insure360-request-error-actions {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.5rem;
    }
    .insure360-request-error-actions form {
        margin: 0;
    }
    #insure360-request-error button,
    #insure360-request-error-debug {
        min-height: 2.5rem;
        border: 1px solid #92400e;
        border-radius: 0.5rem;
        padding: 0.5rem 0.8rem;
        background: #fff;
        color: #78350f;
        font: inherit;
        font-weight: 600;
        cursor: pointer;
    }
    .dark #insure360-request-error > div {
        background: #1f2937;
        color: #f3f4f6;
    }
    .dark #insure360-request-error button,
    #insure360-request-error-debug {
        background: #111827;
        color: #fde68a;
    }
    #insure360-request-error:focus {
        outline: none;
    }
    @media (max-width: 540px) {
        #insure360-request-error:not([hidden]) {
            inset: max(0.5rem, env(safe-area-inset-top)) 0.5rem auto;
        }
    }
</style>
<script>
    {!! file_get_contents(module_path('Filament', 'resources/assets/request-error-context.js')) !!};
    (() => {
        const panelZoomKey = 'insure360:panel-zoom:v1:' + @js ($panelZoomStorageKey);
        const centralErrorOrigin = new URL({{ \Illuminate\Support\Js::from(config('app.url')) }}).origin;
        const panelZoomSteps = [67, 75, 80, 90, 100, 110, 125, 150];

        try {
            const storedPanelZoom = Number(localStorage.getItem(panelZoomKey));
            if (panelZoomSteps.includes(storedPanelZoom)) {
                document.documentElement.style.zoom = storedPanelZoom / 100;
            }
        } catch (e) {}

        const registerRequestFeedback = () => {
            if (!window.Livewire?.interceptRequest || window.__insure360RequestFeedbackRegistered) return;
            window.__insure360RequestFeedbackRegistered = true;
            const statuses = {{ \Illuminate\Support\Js::from(__('http.statuses')) }};
            const reasons = {{ \Illuminate\Support\Js::from(__('http.reasons')) }};
            const connectionLost = {{ \Illuminate\Support\Js::from(__('http.connection_lost')) }};
            const panel = {{ \Illuminate\Support\Js::from(\Filament\Facades\Filament::getCurrentPanel()?->getId()) }};

            window.Livewire.interceptRequest(({ request, onError, onFailure }) => {
                const context = window.Insure360ErrorContext.snapshot(request.payload, panel);
                const requestPath = window.location.pathname;

                const showFailure = (status, copy, response = null) => {
                    const requestId = response?.headers.get('X-Request-ID') || '';
                    const errorUrl = response?.headers.get('X-Local-Error-URL') || '';
                    const feedback = document.getElementById('insure360-request-error');
                    const title = document.getElementById('insure360-request-error-title');
                    const message = document.getElementById('insure360-request-error-message');
                    const form = document.getElementById('insure360-request-error-report');
                    if (!feedback || !title || !message) return false;
                    title.textContent = copy[0];
                    message.textContent = copy[1];
                    if (form) {
                        form.hidden = status < 500;
                        form.elements.error_code.value = String(status);
                        form.elements.path.value = requestPath;
                        form.elements.request_id.value = requestId;
                        form.elements.error_context.value = JSON.stringify(context);
                        form.elements.submission_key.value = window.crypto?.randomUUID?.() ?? form.elements.submission_key.value;
                    }
                    const steps = document.getElementById('insure360-request-error-next-steps');
                    if (steps) steps.hidden = status < 500;
                    const reference = document.getElementById('insure360-request-error-reference');
                    if (reference) reference.textContent = requestId ? `Request reference: ${requestId}` : '';
                    const refresh = document.getElementById('insure360-request-error-refresh');
                    if (refresh) refresh.onclick = () => window.location.reload();
                    const dismiss = document.getElementById('insure360-request-error-dismiss');
                    if (dismiss)
                        dismiss.onclick = () => {
                            feedback.hidden = true;
                        };
                    const debug = document.getElementById('insure360-request-error-debug');
                    const copyLink = document.getElementById('insure360-request-error-copy');
                    const result = document.getElementById('insure360-request-error-copy-result');
                    const savedErrorUrl = URL.canParse(errorUrl) ? new URL(errorUrl) : null;
                    const canOpen = status >= 500 && savedErrorUrl && savedErrorUrl.origin === centralErrorOrigin && savedErrorUrl.pathname.startsWith('/_local/error-pages/');
                    if (form) form.elements.local_error_id.value = canOpen ? savedErrorUrl.pathname.split('/').filter(Boolean).pop() : '';
                    if (debug) {
                        debug.hidden = !canOpen;
                        debug.textContent = `Open ${status} error page`;
                        if (canOpen) debug.href = savedErrorUrl.href;
                        else debug.removeAttribute('href');
                    }
                    if (result) result.textContent = '';
                    if (copyLink) {
                        copyLink.hidden = !canOpen;
                        copyLink.onclick = async () => {
                            try {
                                await navigator.clipboard.writeText(savedErrorUrl.href);
                                if (result) result.textContent = 'Link copied. You can bookmark it for later.';
                            } catch {
                                if (result) result.textContent = 'Right-click Open error page and copy its link, or bookmark the page after opening it.';
                            }
                        };
                    }
                    feedback.hidden = false;
                    feedback.focus({ preventScroll: true });
                    return true;
                };

                onError(({ response, body, preventDefault }) => {
                    if (response.ok || response.aborted) return;
                    const status = response.status;
                    let code = null;
                    if (response.headers.get('Content-Type')?.includes('application/json')) {
                        try {
                            code = JSON.parse(body)?.code;
                        } catch {}
                    }
                    const copy = Object.hasOwn(reasons, code) ? reasons[code] : (statuses[status] ?? statuses[status >= 500 ? 500 : 400]);
                    if (showFailure(status, copy, response)) preventDefault();
                });
                onFailure(({ error }) => {
                    if (error?.name !== 'AbortError') showFailure(0, connectionLost);
                });
            });
        };

        document.addEventListener('livewire:init', registerRequestFeedback, { once: true });
        registerRequestFeedback();
    })();
</script>
