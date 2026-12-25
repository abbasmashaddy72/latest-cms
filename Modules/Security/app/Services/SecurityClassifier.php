<?php

declare(strict_types=1);

namespace Modules\Security\Services;

class SecurityClassifier
{
    public function severity(string $type): string
    {
        return match (true) {
            str_starts_with($type, 'impersonation'), str_starts_with($type, 'role.'), str_starts_with($type, 'permission.'), str_starts_with($type, 'password.'), str_starts_with($type, 'financial.'), str_starts_with($type, 'tenant.delete'), str_starts_with($type, 'suspicious.') => 'critical',
            str_starts_with($type, 'authentication.failed'), str_starts_with($type, 'firewall.'), str_starts_with($type, 'upload.rejected') => 'warning',
            default => 'info',
        };
    }
}
