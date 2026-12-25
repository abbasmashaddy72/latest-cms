<div class="space-y-3 rounded-xl border border-amber-300 bg-amber-50 p-5 text-amber-950 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100" role="alert">
    <strong class="font-semibold">{{ __('cms::blade.component_preview_complete_label') }}</strong>
    <ul class="list-inside list-disc space-y-1 text-sm">
        @foreach ($errors as $messages)
            @foreach ((array) $messages as $message)
                <li>{{ $message }}</li>
            @endforeach
        @endforeach
    </ul>
</div>
