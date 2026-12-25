<?php

declare(strict_types=1);

namespace Modules\IAM\Filament\Pages\Auth;

use Filament\Auth\Http\Responses\Contracts\PasswordResetResponse;
use Filament\Auth\Pages\PasswordReset\ResetPassword;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;
use Modules\IAM\Services\ExternalAccountSessions;

class ExternalResetPassword extends ResetPassword
{
    public function resetPassword(): ?PasswordResetResponse
    {
        $guard = Filament::getAuthGuard();
        abort_unless(in_array($guard, ExternalAccountSessions::GUARDS, true), 403);
        $provider = config('auth.guards.' . $guard . '.provider');
        $actor = Auth::createUserProvider($provider)->retrieveByCredentials(['email' => $this->email]);

        if ($actor === null) {
            return parent::resetPassword();
        }

        return $actor->getConnection()->transaction(function () use ($actor, $guard): ?PasswordResetResponse {
            $fresh = $actor->newQuery()
                ->whereKey($actor->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            app(ExternalAccountSessions::class)->current($guard, $fresh);
            abort_unless($fresh->canAccessPanel(Filament::getCurrentOrDefaultPanel()), 403);

            return parent::resetPassword();
        }, 3);
    }
}
