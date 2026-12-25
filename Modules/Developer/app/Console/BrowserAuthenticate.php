<?php

declare(strict_types=1);

namespace Modules\Developer\Console;

use Filament\Facades\Filament;
use Illuminate\Console\Command;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Http\Request;
use Modules\IAM\Models\CentralUser;
use Modules\IAM\Models\TenantUser;
use Modules\Tenant\Http\Middleware\IsolateTenantSession;
use Modules\Tenant\Models\Tenant;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/** Local CLI equivalent of actingAs; never exposes an HTTP login bypass or reads passwords. */
class BrowserAuthenticate extends Command
{
    protected $signature = 'browser:authenticate {--panel=} {--origin=} {--state=} {--identity-hash=}';

    protected $description = 'Prepare a private local browser session for an existing authorized panel actor.';

    public function handle(): int
    {
        if (! app()->environment('local') || tenancy()->initialized) {
            $this->error('Automatic browser authentication requires local central CLI context.');

            return self::FAILURE;
        }
        $origin = (string) $this->option('origin');
        $host = parse_url($origin, PHP_URL_HOST);
        $state = (string) $this->option('state');
        if (! is_string($host) || ! str_ends_with($host, '.test') || ! preg_match('~^https?://' . preg_quote($host, '~') . '$~D', $origin) || ! preg_match('/^[a-z0-9-]+\.json$/D', $state)) {
            throw new RuntimeException('Only local .test origins and private state basenames are supported.');
        }
        $directory = storage_path('framework/testing/browser-auth');
        if (is_link($directory) || is_link($directory . '/' . $state)) {
            throw new RuntimeException('Browser authentication paths cannot be symlinks.');
        }
        $panel = Filament::getPanel((string) $this->option('panel'));
        $tenant = Tenant::query()
            ->whereHas('domains', fn ($query) => $query->where('domain', $host))
            ->first();
        if (! $tenant && $host !== parse_url(config('app.url'), PHP_URL_HOST)) {
            throw new RuntimeException('Origin must identify an existing Client or the configured Central application.');
        }
        $prepare = function () use ($panel, $origin, $directory, $state): void {
            Filament::setCurrentPanel($panel);
            $guard = $panel->getAuthGuard();
            if (($guard === 'tenant') !== tenancy()->initialized) {
                throw new RuntimeException('Panel guard does not match the selected origin.');
            }
            $model = tenancy()->initialized ? TenantUser::class : CentralUser::class;
            $user = $model::query()
                ->where('is_active', true)
                ->whereNotNull('email_verified_at')
                ->role('Super Admin', $guard)
                ->orderBy('id')
                ->first();
            if (! $user || ! $user->canAccessPanel($panel)) {
                throw new RuntimeException('No active verified existing Super Admin can access this panel.');
            }
            if (! in_array(config('session.driver'), ['file', 'database', 'redis'], true)) {
                throw new RuntimeException('Automatic browser authentication requires a server-side persistent session driver.');
            }
            $request = Request::create($origin . '/' . ltrim($panel->getPath(), '/'));
            app(IsolateTenantSession::class)->handle($request, function () use ($guard, $user, $origin, $directory, $state): Response {
                $session = app('session')->driver();
                $session->start();
                $session->regenerate(true);
                $session->put(auth($guard)->getName(), $user->getAuthIdentifier());
                if (tenancy()->initialized) {
                    $session->put('_tenant_id', tenant()->getTenantKey());
                }
                $session->save();
                $name = $session->getName();
                $encrypter = app('encrypter');
                $cookie = $encrypter->encrypt(CookieValuePrefix::create($name, $encrypter->getKey()) . $session->getId(), EncryptCookies::serialized($name));
                if (! is_dir($directory)) {
                    mkdir($directory, 0700, true);
                }
                chmod($directory, 0700);
                $payload = [
                    'insure360_origin' => $origin,
                    'insure360_identity_hash' => $this->option('identity-hash'),
                    'authentication_mode' => 'local-cli-session',
                    'cookies' => [[
                        'name' => $name,
                        'value' => $cookie,
                        'url' => $origin,
                        'httpOnly' => true,
                        'secure' => str_starts_with($origin, 'https:'),
                        'sameSite' => 'Lax',
                        'expires' => now()->addMinutes(10)->timestamp,
                    ]],
                    'origins' => [],
                ];
                $file = $directory . '/' . $state;
                $previousMask = umask(0077);

                try {
                    file_put_contents($file, json_encode($payload, JSON_THROW_ON_ERROR), LOCK_EX);
                    chmod($file, 0600);
                } finally {
                    umask($previousMask);
                }

                return new Response;
            });
        };
        if ($tenant) {
            $tenant->run($prepare);
        } else {
            $prepare();
        }
        $this->info('Private local browser session prepared; password/MFA login is not under test.');

        return self::SUCCESS;
    }
}
