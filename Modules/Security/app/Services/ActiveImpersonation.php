<?php

declare(strict_types=1);

namespace Modules\Security\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Security\Models\ImpersonationSession;

class ActiveImpersonation
{
    public function current(?Request $request = null): ?ImpersonationSession
    {
        $request ??= request();

        if (! tenancy()->initialized || ! $request->hasSession()) {
            return null;
        }

        $id = $request->session()->get('security.impersonation');
        $subject = Auth::guard('tenant')->user();

        if (! is_string($id) || $id === '' || ! $subject) {
            return null;
        }

        $lease = ImpersonationSession::query()->find($id);

        if (! $lease || ! $lease->started_at || $lease->ended_at
            || (int) $lease->active_until_epoch <= now()->timestamp
            || (string) $lease->tenant_key !== (string) tenant('id')
            || (string) $lease->subject_key !== (string) $subject->getAuthIdentifier()) {
            return null;
        }

        return $lease;
    }
}
