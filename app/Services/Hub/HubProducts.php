<?php

namespace App\Services\Hub;

use Illuminate\Support\Facades\Auth;

/** The Anysio products the signed-in person can open, kept for the session for the "Change Product" menu. */
final class HubProducts
{
    public const SESSION_KEY = 'hub.products';

    /** Ask the hub again after this long, so newly granted products appear without signing in again. */
    private const REFRESH_SECONDS = 600;

    /** Show "Change Product" only when the person can open another Anysio product. */
    public static function canChange(): bool
    {
        return HubMode::enabled() && count(self::all()) > 1;
    }

    /** @return list<array{key: string, name: string, url: string, current: bool}> */
    public static function all(): array
    {
        $stored = session(self::SESSION_KEY);
        if (! is_array($stored) || ! isset($stored['at'], $stored['list']) || now()->timestamp - $stored['at'] > self::REFRESH_SECONDS) {
            // Set at sign-in, then refreshed from the hub now and then.
            $products = [];
            $hubUserId = Auth::user()?->hub_user_id;
            if ($hubUserId) {
                try {
                    $products = app(HubClient::class)->account($hubUserId)['products'] ?? [];
                } catch (HubException) {
                    // Already logged by HubClient; the menu simply leaves the item out.
                }
            }
            self::remember($products);
        }

        return (array) session(self::SESSION_KEY.'.list');
    }

    /** Keep only well-formed products with a web link. */
    public static function remember(mixed $products): void
    {
        $clean = collect(is_array($products) ? $products : [])
            ->filter(fn ($p) => is_array($p) && filled($p['name'] ?? null) && preg_match('#^https?://#i', (string) ($p['url'] ?? '')))
            ->map(fn (array $p) => [
                'key' => (string) ($p['key'] ?? ''),
                'name' => (string) $p['name'],
                'url' => (string) $p['url'],
                'current' => (bool) ($p['current'] ?? false),
            ])->values()->all();

        session()->put(self::SESSION_KEY, ['at' => now()->timestamp, 'list' => $clean]);
    }
}
