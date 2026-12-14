<?php

namespace App\Services\Hub;

/** One place that answers "is the Anysio hub in charge of accounts and billing?". */
final class HubMode
{
    public static function enabled(): bool
    {
        return config('hub.driver') === 'hub';
    }

    /** Link to a hub page, e.g. HubMode::url('billing'). */
    public static function url(string $path = ''): string
    {
        return config('hub.url').'/'.ltrim($path, '/');
    }
}
