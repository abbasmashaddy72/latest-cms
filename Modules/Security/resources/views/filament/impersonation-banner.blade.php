@php
    $subject = auth('tenant')->user();
    $operator = \Modules\IAM\Models\CentralUser::query()->find($lease->actor_key);
@endphp

<div class="z-50 mx-auto w-full max-w-6xl" style="position: fixed; top: 0.75rem; left: 50%; z-index: 100; width: min(calc(100% - 1.5rem), 72rem); transform: translateX(-50%)">
    <aside
        aria-label="{{ __('security::blade.active_impersonation_label') }}"
        role="status"
        class="flex w-full flex-col gap-3 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-slate-900 shadow-xl sm:flex-row sm:items-center sm:justify-between sm:gap-6 dark:border-amber-700 dark:bg-amber-950 dark:text-white">
        <div class="min-w-0 flex-1">
            <p class="font-bold text-amber-800 dark:text-amber-300">{{ __('security::blade.impersonation_impersonation_active') }}</p>
            <p class="mt-1 text-sm break-words">{{ __('security::blade.signed_in_as') }} <strong>{{ $subject?->name }}</strong> ({{ $subject?->email }})</p>
            <p class="mt-1 text-xs break-words text-slate-600 dark:text-slate-300">{{ __('security::blade.impersonation_operator_label') }} {{ $operator?->name ?? __('security::blade.central_administrator_label') }} {{ __('security::blade.impersonation_tenant_label') }} {{ $lease->tenant_key }}</p>
        </div>
        <form method="POST" action="{{ route('impersonation.stop') }}" class="shrink-0 self-start sm:self-center">
            @csrf
            <button
                type="submit"
                class="rounded-lg bg-amber-600 px-4 py-2 text-sm font-semibold text-white hover:bg-amber-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-600">
                {{ __('security::blade.impersonation_stop_impersonation') }}
            </button>
        </form>
    </aside>
</div>
