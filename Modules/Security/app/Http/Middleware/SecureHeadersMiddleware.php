<?php

declare(strict_types=1);

namespace Modules\Security\Http\Middleware;

use Aws\S3\S3Client;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecureHeadersMiddleware
{
    /**
     * Add security headers to protect against common web vulnerabilities.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        if ($request->isSecure() && config('security.hsts')) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }
        $contentSecurityPolicy = [
            "default-src 'self'",
            "frame-src 'self' https://*.razorpay.com",
            "connect-src 'self' https://*.razorpay.com https://nominatim.openstreetmap.org https://*.tile.openstreetmap.org",
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://fonts.bunny.net",
            "font-src 'self' https://fonts.bunny.net https://fonts.gstatic.com",
            "img-src 'self' https://ui-avatars.com https://*.tile.openstreetmap.org data: blob:",
            "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://*.razorpay.com",
            "worker-src 'self' blob:",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
        ];
        $origins = config('security.asset_origins', []);
        $storageOrigins = $this->storageOrigins();

        foreach ($contentSecurityPolicy as &$directive) {
            if (preg_match('/^(img-src|connect-src) /', $directive) && $storageOrigins !== []) {
                $directive .= ' ' . implode(' ', $storageOrigins);
            }
            if (preg_match('/^(img-src|connect-src|style-src|font-src|script-src) /', $directive)) {
                $directive .= ' ' . implode(' ', array_filter($origins, fn (string $origin): bool => preg_match('~^https://[a-zA-Z0-9.*:-]+$~', $origin) === 1));
            }
        }
        unset($directive);
        // Browsers enforce every CSP header; retain a route's stricter policy as well.
        $response->headers->set(config('security.csp_report_only') ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy', implode('; ', $contentSecurityPolicy), false);
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'geolocation=(self), camera=(self), microphone=()');

        if ($request->user() || $request->is('livewire/*', 'livewire-*/*') || $request->is('*/login')) {
            $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        }
        $response->headers->set('Cross-Origin-Resource-Policy', 'same-site');

        return $response;
    }

    /** @return list<string> */
    private function storageOrigins(): array
    {
        $origins = [];
        foreach (config('filesystems.disks', []) as $disk) {
            if (($disk['driver'] ?? null) !== 's3') {
                continue;
            }
            $urls = [$disk['url'] ?? null, $disk['temporary_url'] ?? null, $disk['endpoint'] ?? null];
            if (filled($disk['bucket'] ?? null) && filled($disk['region'] ?? null)) {
                // Resolve AWS addressing locally, without credentials, signing or an S3 request.
                $options = array_intersect_key($disk, array_flip([
                    'region',
                    'endpoint',
                    'use_path_style_endpoint',
                    'bucket_endpoint',
                    'use_accelerate_endpoint',
                    'use_dual_stack_endpoint',
                    'use_fips_endpoint',
                    's3_us_east_1_regional_endpoint',
                ]));
                $options = array_filter($options, static fn (mixed $value): bool => $value !== null && $value !== '');
                $client = new S3Client([
                    ...$options,
                    'version' => 'latest',
                    'credentials' => false,
                ]);
                $urls[] = $client->getObjectUrl($disk['bucket'], 'livewire-tmp/csp-origin');
            }
            foreach ($urls as $url) {
                $parts = is_string($url) ? parse_url($url) : false;
                if (! is_array($parts) || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true)
                    || isset($parts['user']) || isset($parts['pass'])
                    || preg_match('/^[a-z0-9.-]+$/iD', $parts['host'] ?? '') !== 1) {
                    continue;
                }
                $origins[] = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
            }
        }

        return array_values(array_unique($origins));
    }
}
