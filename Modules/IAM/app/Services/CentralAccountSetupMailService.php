<?php

declare(strict_types=1);

namespace Modules\IAM\Services;

use Filament\Panel;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Modules\Comms\Contracts\EmailTransport;
use Modules\IAM\Mail\CentralAccountSetupMail;
use Modules\IAM\Models\CentralUser;
use RuntimeException;

class CentralAccountSetupMailService
{
    public function send(CentralUser $user, ?Panel $panel): void
    {
        if ($panel === null || $panel->getAuthGuard() !== 'web' || $panel->getAuthPasswordBroker() !== 'users') {
            throw new RuntimeException('A central authentication panel is required to send account setup instructions.');
        }

        $user = CentralUser::query()
            ->whereKey($user->getKey())
            ->where('is_active', true)
            ->firstOrFail();
        $loginUrl = url('/' . trim((string) $panel->getPath(), '/') . '/login');
        $token = Password::broker('users')->createToken($user);
        $setupUrl = URL::temporarySignedRoute(
            $panel->generateRouteName('auth.password-reset.reset'),
            now()->addMinutes((int) config('auth.passwords.users.expire', 60)),
            ['token' => $token, 'email' => $user->email],
        );

        app(EmailTransport::class)->send(new CentralAccountSetupMail(
            recipientName: (string) $user->name,
            email: (string) $user->email,
            loginUrl: $loginUrl,
            setupUrl: $setupUrl,
        ), (string) $user->email);
    }
}
