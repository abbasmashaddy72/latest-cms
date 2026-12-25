<dl class="divide-y dark:divide-gray-700">
    @foreach ($submission->payload as $key => $value)
        <div class="py-3">
            <dt class="text-sm font-semibold">{{ $key }}</dt>
            <dd class="mt-1 text-sm whitespace-pre-wrap">{{ is_bool($value) ? ($value ? __('cms::labels.website.yes') : __('cms::labels.website.no')) : $value }}</dd>
        </div>
    @endforeach
</dl>
