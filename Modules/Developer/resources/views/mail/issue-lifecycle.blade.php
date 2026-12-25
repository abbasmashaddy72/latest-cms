<!doctype html>
<html lang="{{ app()->getLocale() }}">
<body>
    <h1>{{ __('developer::notifications.issue_mail.' . $event . '.title', ['id' => $issueId]) }}</h1>
    <p>{{ __('developer::notifications.issue_mail.' . $event . '.description') }}</p>
    <p>{{ __('developer::labels.severity') }}: {{ $severity }} · {{ __('developer::labels.module') }}: {{ $module }}</p>
    <p><a href="{{ $reportUrl }}">{{ __('developer::notifications.issue_mail.open_report') }}</a></p>
    <p>{{ __('developer::notifications.issue_mail.privacy') }}</p>
</body>
</html>
