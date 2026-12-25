<div class="space-y-4 text-sm">
    <p><strong>{{ __('developer::blade.finding_evidence_rule') }}</strong> {{ $finding->rule_id }} ·
    @include ('developer::filament.partials.status-badge', ['value' => $finding->severity])
    @include ('developer::filament.partials.status-badge', ['value' => $finding->status])</p>
    <p><strong>{{ __('developer::blade.finding_evidence_modulefile') }}</strong> {{ $finding->module }} · {{ $finding->file }}</p>
    <p><strong>{{ __('developer::blade.finding_evidence_source') }}</strong> <span class="break-all">{{ $finding->source_hash }}</span></p>
    <p>
        <strong>{{ __('developer::blade.finding_observed_scan') }}</strong>
        @if ($run)
            #{{ $run->id }} · {{ $run->created_at }} · {{ $run->analyzer_version }}
        @else
            {{ __('developer::blade.finding_verification_missing_notice') }}
        @endif
    </p>
    <p><a href="{{ $reportUrl }}" class="text-primary-600 underline">{{ __('developer::blade.open_current_architecture_compliance') }}</a></p>
    <h3 class="font-semibold">{{ __('developer::blade.latest_review_history') }}</h3>
    @forelse ($reviews as $review)
        <p>{{
            __('developer::blade.finding_evidence_owner_summary', [
                'value_1' => $review->created_at,
                'value_2' => \Modules\Developer\Enums\OperationalStatusEnum::labelFor($review->status),
                'value_3' => $review->owner,
                'value_4' => $review->reason,
            ])
        }}</p>
    @empty
        <p>{{ __('developer::blade.no_recorded_review_transitions') }}</p>
    @endforelse
    <p class="text-gray-500">{{ __('developer::blade.remediation_evidence_link_guidance') }}</p>
</div>
