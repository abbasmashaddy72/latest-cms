<?php

declare(strict_types=1);

namespace Modules\CMS\Auth;

use Filament\Auth\Pages\Login;
use Illuminate\Contracts\Support\Htmlable;

class CMSPanelLogin extends Login
{
    public function getHeading(): string|Htmlable
    {
        return __('cms::labels.login.cms') !== 'cms::labels.login.cms'
            ? __('cms::labels.login.cms')
            : 'Sign in';
    }
}
