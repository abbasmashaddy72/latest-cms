<?php

declare(strict_types=1);

namespace Modules\Security\Contracts;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

interface ImpersonationGateway
{
    public function issue(string $tenantId, string $subjectId, string $redirect, string $reason): string;

    public function redeem(string $raw, Request $request): RedirectResponse;

    public function active(Request $request): bool;

    public function end(Request $request, string $outcome = 'ended'): void;
}
