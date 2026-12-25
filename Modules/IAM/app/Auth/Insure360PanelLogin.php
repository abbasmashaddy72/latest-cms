<?php

declare(strict_types=1);

namespace Modules\IAM\Auth;

use Filament\Auth\Pages\Login;
use Illuminate\Contracts\Support\Htmlable;

class Insure360PanelLogin extends Login
{
    public function getHeading(): string|Htmlable
    {
        return __('labels.login.insurance_panel', [
            'app' => config('custom.central_name'),
        ]);
    }
}
