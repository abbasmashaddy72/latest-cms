<?php

declare(strict_types=1);

namespace Modules\Base\Support;

use Modules\Base\Contracts\CurrencyContext;

class DefaultCurrencyContext implements CurrencyContext
{
    public function symbol(): string
    {
        return '₹';
    }
}
