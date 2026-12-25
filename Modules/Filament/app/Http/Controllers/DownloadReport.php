<?php

declare(strict_types=1);

namespace Modules\Filament\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use Modules\Base\Settings\SettingsContextResolver;
use Modules\Base\Settings\SettingsScope;
use Modules\Filament\Models\GeneratedReport;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DownloadReport
{
    public function __invoke(GeneratedReport $report): StreamedResponse
    {
        $context = app(SettingsContextResolver::class)->resolve(SettingsScope::Both);
        $user = auth($context->scope === 'tenant' ? 'tenant' : 'web')->user();
        abort_unless($user && $user::class === $report->user_type && (string) $user->getKey() === $report->user_id && $user->can($report->permission), 403);
        abort_unless($report->scope === $context->scope && $report->scope_id === $context->tenantId && $report->expires_at->isFuture(), 404);
        abort_unless(Storage::disk($report->disk)->exists($report->path), 404);

        return Storage::disk($report->disk)
            ->download($report->path, $report->filename, ['Cache-Control' => 'private, no-store']);
    }
}
