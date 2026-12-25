@php ($captureEnabled = $getCaptureInitiallyEnabled() && !$isDisabled())

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        wire:key="{{ $getStatePath() }}.camera.{{ (int) $captureEnabled }}"
        data-camera-enabled="{{ (int) $captureEnabled }}"
        x-data="{
            state: $wire.$entangle({{ \Illuminate\Support\Js::from($getStatePath()) }}),
            stream: null,
            active: false,
            starting: false,
            ready: false,
            error: null,
            captureEnabled: {{ $captureEnabled ? 'true' : 'false' }},
            preview: null,
            facingMode: 'environment',
            requestId: 0,
            async startCamera() {
                if (! this.captureEnabled || this.starting) return;
                this.stopCamera();
                const requestId = this.requestId;
                this.error = null;
                if (! navigator.mediaDevices?.getUserMedia) {
                    this.error = {{ \Illuminate\Support\Js::from(__('filament-infrastructure::labels.camera.not_supported')) }};
                    return;
                }
                this.starting = true;
                try {
                    const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: this.facingMode } }, audio: false });
                    if (requestId !== this.requestId) { stream.getTracks().forEach(track => track.stop()); return; }
                    this.stream = stream;
                    this.active = true;
                    await this.$nextTick();
                    if (requestId !== this.requestId) return;
                    const video = this.$refs.video;
                    video.srcObject = stream;
                    await video.play();
                } catch (error) {
                    if (requestId !== this.requestId) return;
                    this.stopCamera();
                    this.error = error?.name === 'NotAllowedError'
                        ? {{ \Illuminate\Support\Js::from(__('filament-infrastructure::labels.camera.permission_denied')) }}
                        : {{ \Illuminate\Support\Js::from(__('filament-infrastructure::labels.camera.unavailable')) }};
                } finally {
                    if (requestId === this.requestId) this.starting = false;
                }
            },
            stopCamera() {
                this.requestId++;
                this.stream?.getTracks()?.forEach(track => track.stop());
                this.stream = null;
                this.active = false;
                this.starting = false;
                this.ready = false;
                if (this.$refs.video) this.$refs.video.srcObject = null;
            },
            async switchCamera() { this.facingMode = this.facingMode === 'environment' ? 'user' : 'environment'; await this.startCamera(); },
            destroy() { this.stopCamera(); },
            capture() {
                const video = this.$refs.video;
                if (! this.captureEnabled || ! video?.videoWidth) return;
                let width = video.videoWidth;
                let height = video.videoHeight;
                const maxWidth = {{ $getCaptureMaxWidth() ?? 'null' }};
                const maxHeight = {{ $getCaptureMaxHeight() ?? 'null' }};
                const scale = Math.min(1, maxWidth ? maxWidth / width : 1, maxHeight ? maxHeight / height : 1);
                width = Math.round(width * scale); height = Math.round(height * scale);
                const canvas = document.createElement('canvas');
                canvas.width = width; canvas.height = height;
                canvas.getContext('2d').drawImage(video, 0, 0, width, height);
                this.preview = canvas.toDataURL('image/jpeg', {{ $getImageQuality() }} / 100);
                this.state = { data: this.preview, captured_at: new Date().toISOString() };
                this.stopCamera();
            },
            retake() { this.state = null; this.preview = null; this.startCamera(); },
            init() { if (this.state?.data) this.preview = this.state.data; },
        }"
        class="space-y-3">
        <div
            x-show="error"
            x-cloak
            role="alert"
            class="bg-danger-50 text-danger-700 ring-danger-600/20 dark:bg-danger-400/10 dark:text-danger-400 rounded-xl p-3 text-sm ring-1"
            x-text="error"></div>
        <div x-show="!active && !state">
            <x-filament::button type="button" icon="heroicon-m-camera" x-on:click="startCamera()" x-bind:disabled="!captureEnabled || starting">
                {{ __('filament-infrastructure::labels.camera.take_photo') }}
            </x-filament::button>
        </div>
        <div x-show="active" x-cloak class="space-y-3">
            <video x-ref="video" x-on:loadeddata="ready = true" autoplay muted playsinline class="w-full max-w-xl rounded-xl bg-black"></video>
            <div class="flex flex-wrap gap-2">
                <x-filament::button type="button" color="gray" x-on:click="switchCamera()">{{ __('filament-infrastructure::labels.camera.switch') }}</x-filament::button>
                <x-filament::button
                    type="button"
                    icon="heroicon-m-camera"
                    x-bind:disabled="!ready"
                    x-on:click="capture()"
                    >{{ __('filament-infrastructure::labels.camera.capture') }}</x-filament::button
                >
                <x-filament::button type="button" color="gray" x-on:click="stopCamera()">{{ __('filament-infrastructure::labels.camera.cancel') }}</x-filament::button>
            </div>
        </div>
        <div x-show="state" x-cloak class="space-y-3">
            <img x-bind:src="preview || state?.data" class="w-full max-w-xl rounded-xl object-cover ring-1 ring-gray-950/10 dark:ring-white/10" />
            <x-filament::button
                type="button"
                color="gray"
                icon="heroicon-m-arrow-path"
                x-on:click="retake()"
                >{{ __('filament-infrastructure::labels.camera.retake') }}</x-filament::button
            >
        </div>
    </div>
</x-dynamic-component>
