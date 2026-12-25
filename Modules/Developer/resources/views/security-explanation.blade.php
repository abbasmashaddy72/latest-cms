<main>
    <h1>{{ __('developer::blade.explain_security_issue') }}</h1>
    <h2>{{ $finding['issue'] }}</h2>
    <p>{{ $finding['recommended_solution'] }}</p>
    <p>{{ __('developer::blade.security_explanation_confidence') }} {{ $finding['confidence'] }}</p>
    <p>{{ __('developer::blade.security_affected_modules') }} {{ implode(', ', $finding['affected_modules']) }}</p>
    <p>{{ __('developer::blade.security_affected_files') }} {{ implode(', ', $finding['affected_files']) }}</p>
    <ol>
        @foreach ($finding['verification_steps'] as $step)
            <li>{{ $step }}</li>
        @endforeach
    </ol>
    <button type="button" wire:click="analyze">{{ __('developer::blade.analyze_with_ai') }}</button>
    @if ($analysis)
        <pre>{{ json_encode($analysis, JSON_PRETTY_PRINT) }}</pre>
    @endif
    <h2>{{ __('developer::blade.security_remediation_history') }}</h2>
    @foreach ($finding['history'] as $review)
        <p>{{ $review['created_at'] }}</p>
    @endforeach
</main>
