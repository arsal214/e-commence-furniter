<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Best-effort US ZIP for a visitor's IP address, used only to pre-fill the delivery ZIP.
 * One short call to ipwho.is (free, no key; ipapi.co was dropped because it Cloudflare-challenges server requests),
 * cached per IP so a visitor costs at most one lookup a week. Any failure returns null.
 */
class GeoIp
{
    public function zip(?string $ip): ?string
    {
        // Private and reserved addresses (localhost, LAN) have no location. On a local dev machine the
        // visitor is the developer, so ask ipwho.is about this machine's own public (wifi) IP instead.
        if (! $ip || ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            if (! app()->environment('local')) {
                return null;
            }
            $ip = '';
        }

        return Cache::remember('geoip:' . ($ip ?: 'self'), now()->addDays(7), fn () => ['zip' => $this->lookup($ip)])['zip'];
    }

    /** "Jersey City, New Jersey, United States" for the sign-in list; null for local addresses or a failed lookup. */
    public function place(?string $ip): ?string
    {
        if (! $ip || ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return null;
        }

        return Cache::remember('geoip-place:' . $ip, now()->addDays(7), function () use ($ip) {
            try {
                $d = Http::timeout(3)->acceptJson()->get("https://ipwho.is/{$ip}", array_filter(['key' => config('marketplace.geo_ip_key')]))->json();
            } catch (\Throwable) {
                return ['place' => null];
            }

            return ['place' => empty($d['success']) ? null : (implode(', ', array_filter([$d['city'] ?? null, $d['region'] ?? null, $d['country'] ?? null])) ?: null)];
        })['place'];
    }

    private function lookup(string $ip): ?string
    {
        try {
            $r = Http::timeout(4)->acceptJson()->get("https://ipwho.is/{$ip}", array_filter(['key' => config('marketplace.geo_ip_key')]));
            $d = $r->successful() ? $r->json() : [];
        } catch (\Throwable) {
            return null;
        }

        // US only, and only a clean 5-digit ZIP; failed and rate-limited replies have success=false.
        if (empty($d['success']) || ($d['country_code'] ?? '') !== 'US') {
            return null;
        }

        return preg_match('/^\d{5}$/', (string) ($d['postal'] ?? '')) ? $d['postal'] : null;
    }
}
