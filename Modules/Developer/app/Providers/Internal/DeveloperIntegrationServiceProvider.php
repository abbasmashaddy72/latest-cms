<?php

declare(strict_types=1);

namespace Modules\Developer\Providers\Internal;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Base\Contracts\OperationalAlert;
use Modules\Base\Modules\ManifestLoader;
use Modules\Base\Modules\ModuleRegistry;
use Modules\Developer\Http\Controllers\LocalIssueController;
use Modules\Developer\Notifications\DeveloperOperationalAlert;
use Modules\Tenant\Http\Middleware\RequireCentralContext;
use Modules\Tenant\Http\Middleware\ResolveOptionalTenant;

class DeveloperIntegrationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(OperationalAlert::class, DeveloperOperationalAlert::class);
    }

    public function boot(): void
    {
        $registry = app(ModuleRegistry::class);
        $enabled = (new ManifestLoader(base_path('Modules')))->enabled((string) config('modules.activators.file.statuses-file', base_path('modules_statuses.json')), $registry);

        if (in_array('developer', $enabled, true)) {
            Route::middleware(['web', RequireCentralContext::class, 'signed:relative', 'throttle:30,1'])
                ->get('/_local/error-pages/issues/{issue}', LocalIssueController::class)
                ->whereNumber('issue')
                ->name('developer.local-issue');
            Route::middleware([
                'web',
                ResolveOptionalTenant::class,
            ])->get('/developer/security/{findingId}', fn (int $findingId) => view('developer::security-page', compact('findingId')))->name('developer.security.explain');
        }
    }
}
