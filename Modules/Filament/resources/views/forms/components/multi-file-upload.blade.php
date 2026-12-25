@php
    $uploadLabels = array_merge(
        [
            'finalizing' => __('filament::blade.multi_file_upload.finalizing'),
            'failed' => __('filament::blade.multi_file_upload.failed'),
            'hide_files' => __('filament::blade.multi_file_upload.hide_files'),
            'pending' => __('filament::blade.multi_file_upload.pending'),
            'file_item' => __('filament::blade.multi_file_upload.file_item'),
            'show_files' => __('filament::blade.multi_file_upload.show_files'),
            'transferred' => __('filament::blade.multi_file_upload.transferred'),
            'uploaded' => __('filament::blade.multi_file_upload.uploaded'),
            'uploading' => __('filament::blade.multi_file_upload.uploading'),
            'waiting' => __('filament::blade.multi_file_upload.waiting'),
        ],
        $labels ?? [],
    );
    $progressAriaLabel = $progressLabel ?? __('filament::blade.multi_file_upload.progress');
    $submitHelpText = $submitHelp ?? null;
    $wrapperAttributes = new \Illuminate\View\ComponentAttributeBag($extraAttributes ?? []);
@endphp

{{-- The FileUpload child remains Filament's native FilePond field and handles uploads, validation and retry. --}}
<div
    data-multi-file-upload
    {{ $wrapperAttributes }}
    x-data="{
        labels: {{ \Illuminate\Support\Js::from($uploadLabels) }},
        files: {},
        expanded: false,
        listeners: [],
        get total() { return Object.keys(this.files).length },
        get uploaded() { return Object.values(this.files).filter(file => file.status === 'uploaded').length },
        get failed() { return Object.values(this.files).filter(file => file.status === 'failed').length },
        get uploading() { return Object.values(this.files).filter(file => file.status === 'uploading' && file.progress < 1).length },
        get confirming() { return Object.values(this.files).filter(file => file.status === 'uploading' && file.progress === 1).length },
        get pending() { return this.total - this.uploaded - this.failed - this.uploading - this.confirming },
        get percentage() {
            if (! this.total) return 0;
            const transferred = Object.values(this.files).reduce((sum, file) => {
                return sum + (file.status === 'uploaded' ? 1 : (file.status === 'uploading' ? file.progress : 0));
            }, 0);
            return this.uploaded === this.total ? 100 : Math.min(99, Math.floor(transferred / this.total * 100));
        },
        get collapseDetails() { return this.total >= 10 && ! this.expanded && this.failed === 0 },
        get readyForBatch() { return this.uploaded > 0 && this.uploaded + this.failed === this.total },
        init() {
            const events = {
                'FilePond:updatefiles': event => this.syncFiles(event.detail.files ?? event.detail.pond?.getFiles() ?? []),
                'FilePond:processfilestart': event => this.setFile(event.detail.file, 'uploading', 0),
                'FilePond:processfileprogress': event => this.setFile(event.detail.file, 'uploading', event.detail.progress ?? 0),
                'FilePond:processfile': event => this.setFile(event.detail.file, event.detail.error ? 'failed' : 'uploaded', event.detail.error ? 0 : 1),
                'FilePond:processfileabort': event => this.setFile(event.detail.file, 'pending', 0),
                'FilePond:processfilerevert': event => this.setFile(event.detail.file, 'pending', 0),
                'FilePond:addfile': event => {
                    if (event.detail.error) this.setFile(event.detail.file, 'failed', 0);
                },
                'FilePond:error': event => {
                    if (event.detail.file) this.setFile(event.detail.file, 'failed', 0);
                },
            };
            Object.entries(events).forEach(([name, handler]) => {
                this.$el.addEventListener(name, handler);
                this.listeners.push([name, handler]);
            });
        },
        destroy() {
            this.listeners.forEach(([name, handler]) => this.$el.removeEventListener(name, handler));
            this.listeners = [];
        },
        syncFiles(files) {
            const next = {};
            files.forEach(file => {
                if (! file?.id) return;
                const existing = this.files[file.id];
                next[file.id] = existing ?? {
                    name: file.filename ?? file.file?.name ?? this.labels.file_item,
                    status: file.serverId ? 'uploaded' : 'pending',
                    progress: file.serverId ? 1 : 0,
                };
            });
            this.files = next;
        },
        setFile(file, status, progress) {
            if (! file?.id) return;
            const existing = this.files[file.id];
            this.files = {
                ...this.files,
                [file.id]: {
                    name: file.filename ?? existing?.name ?? this.labels.file_item,
                    status,
                    progress: Math.min(1, Math.max(0, Number(progress) || 0)),
                },
            };
        },
    }"
    x-bind:data-file-list-collapsed="collapseDetails ? 'true' : 'false'"
    class="[&[data-file-list-collapsed=true]_.filepond--list-scroller]:invisible [&[data-file-list-collapsed=true]_.filepond--list-scroller]:pointer-events-none [&[data-file-list-collapsed=true]_.filepond--root]:h-auto! [&[data-file-list-collapsed=true]_.filepond--root]:[contain:layout_style]! [&[data-file-list-collapsed=true]_.filepond--drop-label]:relative! [&[data-file-list-collapsed=true]_.filepond--drop-label]:transform-none! [&[data-file-list-collapsed=true]_.filepond--root]:overflow-hidden min-w-0 space-y-3">
    <div
        x-show="total > 0"
        x-cloak
        class="space-y-2 rounded-lg border border-gray-200 bg-gray-50 p-3 dark:border-gray-700 dark:bg-gray-900/60"
        aria-live="polite"
        aria-atomic="true">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <span class="text-sm font-semibold text-gray-950 dark:text-white">
                <span
                    x-text="
                        uploading > 0 ? labels.uploading : confirming > 0 ? labels.finalizing : pending > 0 ? labels.waiting : failed > 0 ? labels.failed : labels.transferred
                    "></span>
                <span class="font-normal text-gray-600 dark:text-gray-300" x-text="`${uploaded} / ${total}`"></span>
            </span>
            <span class="text-primary-700 dark:text-primary-300 text-sm font-semibold tabular-nums" x-text="`${percentage}%`"></span>
        </div>
        <div
            role="progressbar"
            aria-label="{{ $progressAriaLabel }}"
            aria-valuemin="0"
            aria-valuemax="100"
            x-bind:aria-valuenow="percentage"
            class="h-2 overflow-hidden rounded-full bg-gray-200 dark:bg-gray-700">
            <div class="bg-primary-600 dark:bg-primary-400 h-full rounded-full transition-[width] duration-200" x-bind:style="`width: ${percentage}%`"></div>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1 text-xs text-gray-600 dark:text-gray-300">
                <span class="whitespace-nowrap" x-text="`${labels.uploaded}: ${uploaded}`"></span>
                <span class="whitespace-nowrap" x-text="`${labels.uploading}: ${uploading}`"></span>
                <span class="whitespace-nowrap" x-text="`${labels.pending}: ${pending}`"></span>
                <span x-show="confirming > 0" class="whitespace-nowrap" x-text="`${labels.finalizing}: ${confirming}`"></span>
                <span x-show="failed > 0" class="text-danger-700 dark:text-danger-400 font-semibold whitespace-nowrap" x-text="`${labels.failed}: ${failed}`"></span>
            </div>
            <button
                type="button"
                x-show="total >= 10"
                x-on:click="expanded = !expanded"
                x-bind:aria-expanded="expanded.toString()"
                class="text-primary-700 hover:bg-primary-50 focus-visible:outline-primary-600 dark:text-primary-300 shrink-0 rounded-md px-2 py-1 text-xs font-semibold whitespace-nowrap focus-visible:outline-2 focus-visible:outline-offset-2 dark:hover:bg-white/10">
                <span x-text="expanded ? labels.hide_files : `${labels.show_files} (${total})`"></span>
            </button>
        </div>
        @if (filled($submitHelpText))
            <p x-show="readyForBatch" x-cloak class="text-xs text-gray-600 dark:text-gray-300">{{ $submitHelpText }}</p>
        @endif
    </div>

    {{ $getChildSchema() }}
</div>
