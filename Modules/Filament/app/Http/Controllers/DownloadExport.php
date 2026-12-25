<?php

declare(strict_types=1);

namespace Modules\Filament\Http\Controllers;

use Filament\Actions\Exports\Enums\ExportFormat;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Modules\Base\Contracts\ModuleAccess;
use Modules\Base\Contracts\RefreshesModuleAccess;
use Modules\Base\Settings\SettingsContextResolver;
use Modules\Base\Settings\SettingsScope;
use Modules\Filament\Exports\ExportAuthorization;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DownloadExport
{
    public function __invoke(Request $request, Export $export): StreamedResponse
    {
        /** @var ModuleAccess $access */
        $access = app(ModuleAccess::class);

        if ($access instanceof RefreshesModuleAccess) {
            $access->refreshCurrentContext();
        }
        $context = app(SettingsContextResolver::class)->resolve(SettingsScope::Both);
        $authGuard = $context->scope === 'tenant' ? 'tenant' : 'web';
        $actor = auth($authGuard)->user();
        $actor = $actor instanceof Model ? $actor->fresh() : null;
        abort_unless($actor?->is_active, 403);
        // A permissive view policy must never authorize another user's private download.
        abort_unless($export->user?->is($actor), 403);

        if (filled(Gate::getPolicyFor($export::class))) {
            Gate::forUser($actor)->authorize('view', $export);
        } else {
            abort_unless($export->user()->is($actor), 403);
        }
        abort_unless(is_subclass_of($export->exporter, Exporter::class), 403);
        app(ExportAuthorization::class)->authorize($actor, $export->exporter::getModel());
        abort_unless(config('filesystems.disks.' . $export->file_disk . '.visibility', 'private') !== 'public', 403);
        $format = ExportFormat::tryFrom($request->query('format'));
        abort_unless($format !== null, 404);
        $response = $format->getDownloader()($export);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }
}
