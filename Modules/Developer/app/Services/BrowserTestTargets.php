<?php

declare(strict_types=1);

namespace Modules\Developer\Services;

use InvalidArgumentException;
use Modules\Tenant\Enums\ProvisioningStatusEnum;
use Modules\Tenant\Models\Tenant;

final readonly class BrowserTestTargets
{
    public function __construct(private BrowserTestInventory $inventory) {}

    public function discover(): array
    {
        $domains = [];

        foreach (Tenant::query()
            ->select(['id', 'is_active', 'provisioning_status'])
            ->where('is_active', true)
            ->where('provisioning_status', ProvisioningStatusEnum::Ready->value)
            ->with('domains')
            ->orderBy('id')
            ->get() as $tenant) {
            foreach ($tenant->domains as $domain) {
                $domains[] = ['tenant_id' => (string) $tenant->getTenantKey(), 'domain' => (string) $domain->domain];
            }
        }

        return $this->resolve((string) config('app.url'), (array) config('tenancy.central_domains', []), $domains, $this->inventory->export()['panels']);
    }

    public function resolve(string $appUrl, array $centralDomains, array $domains, array $panels): array
    {
        $central = $this->localOrigin($appUrl);

        if (! in_array(parse_url($central, PHP_URL_HOST), $centralDomains, true)) {
            throw new InvalidArgumentException('APP_URL hostname is not registered in tenancy.central_domains.');
        }
        $paths = [];

        foreach ($panels as $panel) {
            foreach ($panel['routes'] as $route) {
                if ($route['name'] === 'filament.' . $panel['id'] . '.auth.login' && ! $route['requires_record']) {
                    $paths[$panel['id']] = $route['uri'];
                }
            }
        }

        foreach (['central', 'insure360', 'cms', 'customer', 'sub-agent'] as $id) {
            if (! isset($paths[$id])) {
                throw new InvalidArgumentException('Registered login route not found for panel: ' . $id);
            }
        }
        $tenants = [];

        foreach ($domains as $domain) {
            $host = strtolower(trim($domain['domain']));

            if (in_array($host, $centralDomains, true)) {
                continue;
            }

            try {
                $origin = $this->localOrigin(parse_url($central, PHP_URL_SCHEME) . '://' . $host . (parse_url($central, PHP_URL_PORT) ? ':' . parse_url($central, PHP_URL_PORT) : ''));
            } catch (InvalidArgumentException) {
                continue;
            }
            $tenants[$host] = [
                'tenant_id' => $domain['tenant_id'],
                'domain' => $host,
                'origin' => $origin,
                'logins' => [
                    'tenant' => $origin . $paths['insure360'],
                    'cms-tenant' => $origin . $paths['cms'],
                    'customer' => $origin . $paths['customer'],
                    'sub-agent' => $origin . $paths['sub-agent'],
                ],
            ];
        }
        ksort($tenants);

        return [
            'central' => $central,
            'logins' => ['central' => $central . $paths['central'], 'cms-central' => $central . $paths['cms']],
            'tenants' => array_values($tenants),
        ];
    }

    private function localOrigin(string $value): string
    {
        $url = parse_url($value);
        $host = strtolower($url['host'] ?? '');
        $local = in_array($host, ['localhost', '[::1]'], true) || preg_match('/(?:\.test|\.localhost|\.local)$/', $host)
            || (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && preg_match('/^(?:127\.|10\.|192\.168\.|172\.(?:1[6-9]|2\d|3[01])\.)/', $host));

        if (! $local || ! in_array($url['scheme'] ?? '', ['http', 'https'], true) || isset($url['user']) || isset($url['pass']) || isset($url['query']) || isset($url['fragment']) || ! in_array($url['path'] ?? '', ['', '/'], true)) {
            throw new InvalidArgumentException('Browser target must be a local HTTP(S) origin without credentials, a path or query.');
        }

        return $url['scheme'] . '://' . $host . (isset($url['port']) ? ':' . $url['port'] : '');
    }
}
