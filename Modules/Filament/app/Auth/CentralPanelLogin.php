<?php

declare(strict_types=1);

namespace Modules\Filament\Auth;

use Filament\Auth\Pages\Login;
use Illuminate\Contracts\Support\Htmlable;

class CentralPanelLogin extends Login
{
    public function getHeading(): string|Htmlable
    {
        return __('labels.login.central');
    }
}
