<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>{{ __('iam::blade.insure360_account_setup_label') }}</title>
</head>
<body style="font-family: Arial, sans-serif; line-height: 1.6; color: #1f2937">
    <p>{{ __('iam::blade.central_hello_label', ['recipient_name' => $recipientName]) }}</p>
    <p>{{ __('iam::blade.central_account_address_description') }} <strong>{{ $email }}</strong>.</p>
    <p><a href="{{ $setupUrl }}">{{ __('iam::blade.set_password_securely_label') }}</a></p>
    <p>{{ __('iam::blade.central_account_password_description') }} <a href="{{ $loginUrl }}">{{ $loginUrl }}</a>.</p>
    <p>{{ __('iam::blade.central_account_invitation_description') }}</p>
</body>
</html>
