<?php

declare(strict_types=1);

namespace Modules\Security\Contracts;

use Modules\Security\Models\SecurityEvent;

interface SecurityNotifier
{
    public function deliver(SecurityEvent $event): void;
}
