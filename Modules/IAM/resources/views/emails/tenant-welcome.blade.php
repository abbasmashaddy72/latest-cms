<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="color-scheme" content="light" />
    <meta name="supported-color-schemes" content="light" />
    <title>{{ __('iam::blade.tenant_welcome_account_label', ['value_1' => $companyName]) }}</title>
</head>
<body style="margin: 0; padding: 0; background: #f4f7fb; color: #172033; font-family: Arial, Helvetica, sans-serif; -webkit-text-size-adjust: 100%">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width: 100%; background: #f4f7fb">
        <tr>
            <td align="center" style="padding: 36px 16px">
                <table role="presentation" width="620" cellspacing="0" cellpadding="0" border="0" style="width: 100%; max-width: 620px">
                    <tr>
                        <td style="padding: 0 6px 18px; text-align: center">
                            <div style="font-size: 13px; font-weight: 700; letter-spacing: 1.6px; text-transform: uppercase; color: #64748b">
                                {{ $platformName }} {{ __('iam::blade.tenant_insurance_platform') }}
                            </div>
                        </td>
                    </tr>

                    <tr>
                        <td style="background: #ffffff; border-radius: 20px; overflow: hidden; box-shadow: 0 10px 35px rgba(15, 23, 42, 0.08)">
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
                                <tr>
                                    <td style="height:7px; background:{{ $primaryColor }}; font-size:0; line-height:0;">&nbsp;</td>
                                </tr>
                                <tr>
                                    <td style="padding: 38px 42px 10px">
                                        <div
                                            style="display:inline-block; padding:7px 12px; border-radius:999px; background:#eef7ff; color:{{ $primaryColor }}; font-size:12px; font-weight:700; letter-spacing:.4px; text-transform:uppercase;">
                                            {{ __('iam::blade.tenant_account_ready') }}
                                        </div>

                                        <h1 style="margin: 18px 0 10px; color: #0f172a; font-size: 28px; line-height: 1.25; font-weight: 700">
                                            {{ __('iam::blade.tenant_welcome_to') }} {{ $companyName }}
                                        </h1>

                                        <p
                                            style="
                                                margin: 0;
                                                color: #64748b;
                                                font-size: 15px;
                                                line-height: 1.7;
                                            ">{{ __('iam::blade.tenant_welcome_admin_description', ['value_1' => $recipientName, 'value_2' => $platformName]) }}</p>
                                    </td>
                                </tr>

                                <tr>
                                    <td style="padding: 22px 42px 8px">
                                        <table
                                            role="presentation"
                                            width="100%"
                                            cellspacing="0"
                                            cellpadding="0"
                                            border="0"
                                            style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 14px">
                                            <tr>
                                                <td
                                                    style="
                                                        padding: 22px 24px 12px;
                                                        color: #64748b;
                                                        font-size: 12px;
                                                        font-weight: 700;
                                                        letter-spacing: 0.8px;
                                                        text-transform: uppercase;
                                                    ">{{ __('iam::blade.tenant_your_account') }}</td>
                                            </tr>
                                            <tr>
                                                <td style="padding: 0 24px 16px">
                                                    <div style="margin-bottom: 6px; color: #94a3b8; font-size: 12px">{{ __('iam::blade.tenant_email_address') }}</div>
                                                    <div style="color: #0f172a; font-size: 15px; font-weight: 700; word-break: break-all">{{ $email }}</div>
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>

                                <tr>
                                    <td align="center" style="padding: 24px 42px 10px">
                                        <a
                                            href="{{ $setupUrl }}"
                                            style="display:inline-block; padding:14px 26px; border-radius:10px; background:{{ $primaryColor }}; color:#ffffff; font-size:15px; font-weight:700; text-decoration:none;">{{ __('iam::blade.set_your_password') }}</a>
                                    </td>
                                </tr>

                                <tr>
                                    <td style="padding: 16px 42px 8px">
                                        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
                                            <tr>
                                                <td style="padding: 14px 16px; border-radius: 10px; background: #fff8e6; color: #854d0e; font-size: 13px; line-height: 1.6">
                                                    <strong>{{ __('iam::blade.tenant_security_notice') }}</strong> {{ __('iam::blade.account_setup_expiry_notice') }}
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>

                                <tr>
                                    <td style="padding: 22px 42px 36px">
                                        <div style="margin-bottom: 6px; color: #94a3b8; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.6px">
                                            {{ __('iam::blade.tenant_welcome_workspace') }}
                                        </div>
                                        <a
                                            href="{{ $domainUrl }}"
                                            style="color:{{ $primaryColor }}; font-size:13px; line-height:1.6; text-decoration:none; word-break:break-all;">{{ $domainUrl }}</a>

                                        <div style="margin-top: 14px; color: #94a3b8; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.6px">
                                            {{ __('iam::blade.tenant_login_url') }}
                                        </div>
                                        <a
                                            href="{{ $loginUrl }}"
                                            style="color:{{ $primaryColor }}; font-size:13px; line-height:1.6; text-decoration:none; word-break:break-all;">{{ $loginUrl }}</a>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <tr>
                        <td
                            style="
                                padding: 22px 16px 0;
                                text-align: center;
                                color: #94a3b8;
                                font-size: 12px;
                                line-height: 1.6;
                            ">{{ __('iam::blade.tenant_welcome_account_description', ['value_1' => $companyName]) }}<br />
                        {{ __('iam::blade.tenant_welcome_insurance_label', ['value_1' => $platformName]) }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
    <p style="text-align: center; color: #64748b; font-size: 12px">{{ $emailFooter ?? '' }}</p>
</body>
</html>
