<?php

declare(strict_types=1);

namespace App\Support;

use App\Contracts\Repositories\TenantRepositoryPort;

/** Bygger cup-spesifikke portal- og registrerings-URL-er fra tenant_domains. */
final class TenantUrlHelper
{
    public function __construct(private readonly TenantRepositoryPort $tenants)
    {
    }

    public function portalUrlForTenant(int $tenantId): string
    {
        $host = $this->tenants->findPrimaryHost($tenantId, 'arrangor');
        $url = self::absoluteUrl($host);

        return $url !== '' ? $url : rtrim((string) ($_ENV['ARRANGOR_PORTAL_URL'] ?? ''), '/');
    }

    public function registerUrlForTenant(int $tenantId): string
    {
        $host = $this->tenants->findPrimaryHost($tenantId, 'public');
        $url = self::absoluteUrl($host, '/auth/register');

        return $url !== '' ? $url : rtrim((string) ($_ENV['PUBLIC_REGISTER_URL'] ?? ''), '/');
    }

    /**
     * @param array<string, mixed> $tenant
     * @return array{arrangor: string, public_register: string}
     */
    public static function urlsFromTenant(array $tenant): array
    {
        $arrangorHost = self::pickHost($tenant, 'arrangor');
        $publicHost = self::pickHost($tenant, 'public');

        return [
            'arrangor' => self::absoluteUrl($arrangorHost),
            'public_register' => self::absoluteUrl($publicHost, '/auth/register'),
        ];
    }

    /**
     * @param array<string, mixed> $tenant
     */
    public static function pickHost(array $tenant, string $purpose): ?string
    {
        $domains = is_array($tenant['domains'] ?? null) ? $tenant['domains'] : [];
        $fallback = null;
        foreach ($domains as $domain) {
            if (!is_array($domain) || ($domain['purpose'] ?? '') !== $purpose) {
                continue;
            }
            $host = trim((string) ($domain['host'] ?? ''));
            if ($host === '') {
                continue;
            }
            if (!empty($domain['is_primary'])) {
                return $host;
            }
            $fallback ??= $host;
        }

        return $fallback;
    }

    public static function absoluteUrl(?string $host, string $path = ''): string
    {
        if ($host === null || trim($host) === '') {
            return '';
        }

        $host = rtrim(trim($host), '/');
        $scheme = str_contains($host, '.local') ? 'http' : 'https';
        $base = $scheme . '://' . $host;
        if ($path === '') {
            return $base;
        }

        return $base . (str_starts_with($path, '/') ? $path : '/' . $path);
    }
}
