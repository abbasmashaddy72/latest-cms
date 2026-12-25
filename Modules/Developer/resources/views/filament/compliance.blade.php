<x-filament-panels::page>
    @php
        $pollScans = $requests->contains(fn($request): bool => in_array($request->status, ['queued', 'running', 'retrying'], true));
    @endphp

    <div @if ($pollScans) wire:poll.10s @endif class="space-y-6">
        <x-filament::section :heading="__('developer::blade.scan_request_history_heading')">
            <div class="space-y-3">
                @forelse ($requests as $request)
                    @php
                        $stageLabel = match ($request->progress_stage) {
                            'fingerprinting' => __('developer::blade.scan_stage_fingerprinting'),
                            'validating_evidence' => __('developer::blade.scan_stage_validating_evidence'),
                            'scanning_foundations' => __('developer::blade.scan_stage_scanning_foundations'),
                            'scanning_modules' => __('developer::blade.scan_stage_scanning_modules'),
                            'validating_requirements' => __('developer::blade.scan_stage_validating_requirements'),
                            'summarizing' => __('developer::blade.scan_stage_summarizing'),
                            'persisting' => __('developer::blade.scan_stage_persisting'),
                            'completed' => __('developer::blade.scan_stage_completed'),
                            'retry_wait' => __('developer::blade.scan_stage_retry_wait'),
                            'failed' => __('developer::blade.scan_stage_failed'),
                            default => __('developer::blade.scan_queue_waiting_notice'),
                        };
                        $progress = max(0, min(100, (int) $request->progress_percent));
                    @endphp
                    <div class="space-y-2 rounded-xl border border-gray-200 p-4 dark:border-gray-700">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-semibold">#{{ $request->id }}</span>
                                @include ('developer::filament.partials.status-badge', ['value' => $request->status])
                                <span class="text-xs text-gray-500 dark:text-gray-400">
                                    {{ $request->created_at?->format(\Modules\Base\Support\LocalizedDateTimeFormats::dateTime()) }} · {{
                                        __('developer::blade.scan_request_attempt_summary', [
                                            'request_id' => $request->id,
                                            'status' => \Modules\Developer\Enums\OperationalStatusEnum::labelFor($request->status),
                                            'attempt' => $request->attempts,
                                            'created_at' => '',
                                        ])
                                    }}
                                </span>
                            </div>
                            <span class="text-sm font-semibold tabular-nums">{{ $progress }}%</span>
                        </div>
                        <p class="text-sm text-gray-600 dark:text-gray-300">{{ __('developer::blade.scan_progress_stage_label', ['stage' => $stageLabel]) }}</p>
                        <div
                            class="h-2 w-full overflow-hidden rounded-full bg-gray-200 dark:bg-gray-700"
                            role="progressbar"
                            aria-valuemin="0"
                            aria-valuemax="100"
                            aria-valuenow="{{ $progress }}">
                            <div class="bg-primary-600 dark:bg-primary-400 h-full rounded-full transition-all duration-500" style="width: {{ $progress }}%"></div>
                        </div>
                        @if ($request->failure_code)
                            <p class="text-danger-600 dark:text-danger-400 text-sm">{{ $request->failure_code }}</p>
                        @endif
                        @if ($request->compliance_run_id)
                            <p class="text-xs text-gray-500 dark:text-gray-400">
                                {{ __('developer::blade.scan_report_reference_label', ['report_id' => $request->compliance_run_id]) }}
                            </p>
                        @endif
                    </div>
                @empty
                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('developer::blade.no_queued_scans_yet') }}</p>
                @endforelse
            </div>
        </x-filament::section>

        @if (!$report)
            <x-filament::section :heading="__('developer::blade.no_scan_available_heading')"> {{ __('developer::blade.run_a_source_scan') }} </x-filament::section>
        @else
            <x-filament::section :heading="__('developer::blade.scan_next_steps')">
                <div class="flex flex-col gap-4">
                    <p class="text-sm text-gray-600 dark:text-gray-300">{{
                        ($report['blocking_count'] ?? 0) > 0
                            ? __('developer::blade.scan_fix_blockers')
                            : __('developer::blade.scan_verify_acceptance')
                    }}</p>
                    <ol class="list-decimal space-y-2 ps-5 text-sm text-gray-700 dark:text-gray-200">
                        <li>{{ __('developer::blade.scan_review_findings') }}</li>
                        <li>{{ __('developer::blade.scan_run_focused_checks') }}</li>
                        <li>{{ __('developer::blade.scan_rerun_after_changes') }}</li>
                    </ol>
                    <div class="flex flex-wrap items-center gap-3">
                        <x-filament::button
                            tag="a"
                            href="#architecture-findings"
                            color="gray"
                            icon="heroicon-o-magnifying-glass"
                            >{{ __('developer::blade.scan_review_action') }}</x-filament::button
                        >
                        @if (app(\Modules\Developer\Services\DeveloperAccess::class)->allows('manage_architecture_findings'))
                            <x-filament::button
                                wire:click="mountAction('scan_modal')"
                                wire:loading.attr="disabled"
                                wire:target="mountAction"
                                icon="heroicon-o-arrow-path"
                                >{{ __('developer::blade.scan_rerun_action') }}</x-filament::button
                            >
                        @endif
                    </div>
                    <details class="rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                        <summary class="cursor-pointer text-sm font-semibold">{{ __('developer::blade.scan_terminal_check') }}</summary>
                        <div class="flex flex-col gap-3 pt-3" x-data="{ copied: false, failed: false }">
                            <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('developer::blade.scan_terminal_help') }}</p>
                            <code x-ref="command" class="overflow-x-auto rounded-lg bg-gray-950 p-3 text-sm text-gray-100">php artisan architecture:check</code>
                            <div class="flex flex-wrap items-center gap-2">
                                <x-filament::button
                                    size="sm"
                                    color="gray"
                                    x-on:click="
                                        navigator.clipboard
                                            .writeText($refs.command.textContent.trim())
                                            .then(() => {
                                                copied = true;
                                                failed = false;
                                            })
                                            .catch(() => {
                                                failed = true;
                                            })
                                    "
                                    >{{ __('developer::blade.scan_copy_command') }}</x-filament::button
                                >
                                <span x-cloak x-show="copied" role="status" class="text-sm text-gray-500">{{ __('developer::blade.scan_command_copied') }}</span>
                                <span x-cloak x-show="failed" role="status" class="text-sm text-gray-500">{{ __('developer::blade.scan_copy_manually') }}</span>
                            </div>
                            <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('developer::messages.scan.cli_read_only') }}</p>
                        </div>
                    </details>
                </div>
            </x-filament::section>
            @livewire (\Modules\Filament\Widgets\StatisticsOverview::class,
                [
                    'statistics' => [
                        [
                            'label' => __('developer::blade.scan_verdict_label'),
                            'value' => \Modules\Developer\Enums\OperationalStatusEnum::labelFor($report['verdict'] ?? 'unknown'),
                            'color' => \Modules\Developer\Enums\OperationalStatusEnum::colorFor($report['verdict'] ?? 'unknown'),
                            'icon' => 'heroicon-o-shield-check'
                        ],
                        [
                            'label' => __('developer::blade.scan_total_findings_label'),
                            'value' => count($report['findings'] ?? []),
                            'color' => 'primary',
                            'icon' => 'heroicon-o-document-magnifying-glass'
                        ],
                        [
                            'label' => __('developer::blade.scan_blocking_findings_label'),
                            'value' => $report['blocking_count'] ?? 0,
                            'color' => ($report['blocking_count'] ?? 0) > 0 ? 'danger' : 'success',
                            'icon' => 'heroicon-o-exclamation-triangle'
                        ],
                        [
                            'label' => __('developer::blade.evidence_status_heading'),
                            'value' => \Modules\Developer\Enums\OperationalStatusEnum::labelFor($ageValid ? 'recent' : 'stale'),
                            'color' => $ageValid ? 'info' : 'warning',
                            'description' => $ageValid ? __('developer::blade.scan_age_source_notice') : __('developer::blade.scan_outdated_notice'),
                            'icon' => 'heroicon-o-clock'
                        ]
                    ]
                ],
                key('compliance-summary'))
            <x-filament::section :heading="__('developer::blade.evidence_status_heading')">
                <div class="space-y-2 text-sm text-gray-600 dark:text-gray-300">
                    <p class="break-all">{{
                        __('developer::blade.scan_source_identity_label', [
                            'source_hash' => $report['source_hash'] ?? '',
                            'generated_at' => $report['generated_at'] ?? '',
                        ])
                    }}</p>
                    <p>{{ __('developer::blade.scan_acceptance_evidence_notice', ['value_1' => $report['analyzer_version'] ?? '']) }}</p>
                    <p>{{ $report['evidence_notice'] ?? __('developer::blade.scan_acceptance_no_report') }}</p>
                    <p>{{
                        __('developer::blade.scan_acceptance_verified', [
                            'checks' => $report['evidence_check_count'] ?? 0,
                            'manifests' => count($report['evidence_manifests'] ?? []),
                        ])
                    }}</p>
                    @if (empty($report['evidence_manifests']))
                        <p>{{ __('developer::blade.scan_acceptance_native_guidance') }}</p>
                    @endif
                    @foreach ($report['evidence_problems'] ?? [] as $problem)
                        <p class="text-warning-700 dark:text-warning-400">{{ $problem }}</p>
                    @endforeach
                </div>
            </x-filament::section>
            @if (isset($report['requirement_coverage']['status_counts']))
                @php
                    $coverage = $report['requirement_coverage'];
                    $coverageStatistics = [];
                    foreach (['row_count' => 'primary', 'original_r_count' => 'info', 'original_b_count' => 'info', 'current_verified_count' => 'success'] as $field => $color) {
                        $coverageStatistics[] = [
                            'label' => __('developer::dashboard.statistics.' . $field),
                            'value' => $coverage[$field],
                            'color' => $color,
                            'icon' => 'heroicon-o-clipboard-document-check',
                        ];
                    }
                    foreach ($coverage['status_counts'] as $status => $count) {
                        $coverageStatistics[] = [
                            'label' => \Modules\Developer\Enums\OperationalStatusEnum::labelFor($status),
                            'value' => number_format((int) $count),
                            'color' => \Modules\Developer\Enums\OperationalStatusEnum::colorFor($status),
                            'icon' => 'heroicon-o-check-badge',
                        ];
                    }
                @endphp
                @livewire (\Modules\Filament\Widgets\StatisticsOverview::class, ['statistics' => $coverageStatistics], key('compliance-coverage'))
            @endif

            <div class="grid gap-4 lg:grid-cols-2 2xl:grid-cols-3">
                @foreach ($report['categories'] ?? [] as $category => $data)
                    @php
                        $status = $data['status'] ?? 'unknown';
                        $static = $data['static_analysis'] ?? ($data['analysis_status'] ?? $status);
                        $blocking = (int) ($data['blocking_count'] ?? 0);
                    @endphp
                    <x-filament::section :heading="ucwords(str_replace('_', ' ', $category))">
                        <div class="space-y-3">
                            <div class="flex flex-wrap items-center gap-2">
                                @if ($status === 'unknown')
                                    <x-filament::badge color="warning">{{ __('developer::blade.scan_acceptance_awaiting') }}</x-filament::badge>
                                @else
                                    @include ('developer::filament.partials.status-badge', ['value' => $status])
                                @endif
                                <x-filament::badge :color="$static === 'static_checked' ? 'info' : 'warning'">
                                    {{ __('developer::blade.scan_static_analysis_label') }}: {{ \Modules\Developer\Enums\OperationalStatusEnum::labelFor((string) $static) }}
                                </x-filament::badge>
                            </div>
                            @if (!empty($data['missing_checks']))
                                <p class="text-xs text-gray-600 dark:text-gray-400">{{ __('developer::blade.scan_acceptance_missing_checks', ['checks' => implode(', ', $data['missing_checks'])]) }}</p>
                            @endif
                            @if (!empty($data['unsuccessful_checks']))
                                <p class="text-danger-600 dark:text-danger-400 text-xs">{{
                                    __('developer::blade.scan_acceptance_unsuccessful_checks', [
                                        'checks' => implode(', ', $data['unsuccessful_checks']),
                                    ])
                                }}</p>
                            @endif
                            @if ($status === 'unknown')
                                <p class="text-warning-700 dark:text-warning-400 text-sm font-medium">{{ __('developer::blade.scan_missing_evidence_label') }}</p>
                            @endif
                            <p class="text-sm text-gray-600 dark:text-gray-300">{{ $data['basis'] ?? '' }}</p>
                            <div class="flex flex-wrap gap-2">
                                <x-filament::badge color="gray">{{ __('developer::blade.scan_total_findings_label') }}: {{ $data['finding_count'] ?? 0 }}</x-filament::badge>
                                <x-filament::badge :color="$blocking > 0 ? 'danger' : 'success'">
                                    {{ __('developer::blade.scan_blocking_findings_label') }}: {{ $blocking }}
                                </x-filament::badge>
                            </div>
                            @if (!empty($data['evidence']))
                                <div class="space-y-2 border-t border-gray-200 pt-3 dark:border-gray-700">
                                    <p class="text-xs font-semibold">{{ __('developer::blade.scan_runtime_evidence_label') }}</p>
                                    @foreach ($data['evidence'] as $id => $evidence)
                                        <div class="flex flex-wrap items-center gap-2 text-xs">
                                            @include ('developer::filament.partials.status-badge', ['value' => $evidence['status'] ?? 'unknown'])
                                            <span class="break-all">{{ $id }}</span>
                                        </div>
                                        <p class="text-xs break-all text-gray-500 dark:text-gray-400">{{ $evidence['artifact'] ?? '' }} · {{ $evidence['generated_at'] ?? '' }}</p>
                                    @endforeach
                                </div>
                            @endif
                            <p class="text-xs text-gray-400 dark:text-gray-500">{{ $data['checked_at'] ?? ($report['generated_at'] ?? '') }}</p>
                        </div>
                    </x-filament::section>
                @endforeach
            </div>

            <div id="architecture-findings" class="scroll-mt-24"></div>
            <x-filament::section :heading="__('developer::blade.compliance_findings_heading')">
                <div class="divide-y divide-gray-200 dark:divide-gray-700">
                    @foreach (array_slice($report['findings'] ?? [], 0, 200) as $finding)
                        <article class="space-y-2 py-4 first:pt-0 last:pb-0">
                            <div class="flex flex-wrap items-center gap-2">
                                @include ('developer::filament.partials.status-badge', ['value' => $finding['severity'] ?? 'unknown'])
                                <span class="text-sm font-semibold">{{ $finding['rule_id'] ?? '' }}</span>
                            </div>
                            <p class="text-xs break-all text-gray-500 dark:text-gray-400">{{ $finding['file'] ?? '' }} · {{ $finding['owner'] ?? '' }}</p>
                            <p class="text-sm">{{ $finding['reason'] ?? '' }}</p>
                        </article>
                    @endforeach
                    @if (count($report['findings'] ?? []) > 200)
                        <p class="pt-3 text-sm text-gray-500 dark:text-gray-400">{{ __('developer::blade.scan_findings_limit_notice') }}</p>
                    @endif
                </div>
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
