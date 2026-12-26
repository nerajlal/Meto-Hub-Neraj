<?php

namespace App\Services;

use App\Models\Tenant;

class StoreDomains
{
    public function normalizeHost(?string $host): string
    {
        $host = strtolower(rtrim(trim((string) $host), '.'));
        if (str_contains($host, ':')) {
            $host = (string) parse_url('http://'.$host, PHP_URL_HOST);
        }

        return strtolower(rtrim($host, '.'));
    }

    public function base(): string
    {
        return strtolower((string) (config('store_domains.base') ?: parse_url(config('app.url'), PHP_URL_HOST)));
    }

    public function withinNamespace(string $host): bool
    {
        $host = $this->normalizeHost($host);

        return $this->base() !== '' && str_ends_with($host, '.'.$this->base());
    }

    public function availableHostname(string $host): bool
    {
        $host = $this->normalizeHost($host);
        if (! $this->withinNamespace($host)) {
            return false;
        }
        $label = substr($host, 0, -strlen('.'.$this->base()));

        return strlen($label) <= 63
            && (bool) preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $label)
            && ! in_array($label, config('store_domains.reserved'), true);
    }

    public function resolveHostTenant(?string $host): ?Tenant
    {
        $host = $this->normalizeHost($host);
        if ($host === '' || app(IntegrationDomainVerification::class)->isPlatformHost($host)) {
            return null;
        }
        if ($this->withinNamespace($host)) {
            if (! $this->availableHostname($host)) {
                return null;
            }

            return Tenant::where('domain', $host)->first();
        }

        $candidates = [$host];
        if (str_starts_with($host, 'www.')) {
            $candidates[] = substr($host, 4);
        } else {
            $candidates[] = 'www.'.$host;
        }

        $matches = Tenant::whereIn('domain', $candidates)->get();

        return $matches->firstWhere('domain', $host) ?? $matches->first();
    }

    public function domainConflictExists(string $domain, int $ignoreTenantId): bool
    {
        $domain = $this->normalizeHost($domain);
        $candidates = [$domain];
        if (! $this->withinNamespace($domain)) {
            $candidates[] = str_starts_with($domain, 'www.') ? substr($domain, 4) : 'www.'.$domain;
        }

        return Tenant::where('id', '!=', $ignoreTenantId)->whereIn('domain', $candidates)->exists();
    }

    public function canServeTls(string $host): bool
    {
        $host = $this->normalizeHost($host);
        if (
            $host === ''
            || ! str_contains($host, '.')
            || ! filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            || filter_var($host, FILTER_VALIDATE_IP)
            || in_array($host, ['localhost', 'localhost.localdomain'], true)
            || str_ends_with($host, '.local')
        ) {
            return false;
        }

        if (app(IntegrationDomainVerification::class)->isPlatformHost($host)) {
            return true;
        }

        $tenant = $this->resolveHostTenant($host);
        if (! $tenant) {
            return false;
        }

        $access = app(PlanAccess::class);

        return $access->storefrontAvailable($tenant) && $access->storefrontDomainAvailable($tenant);
    }
}
