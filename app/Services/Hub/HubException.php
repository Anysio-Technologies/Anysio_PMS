<?php

namespace App\Services\Hub;

use RuntimeException;

/** A hub call failed; the message is safe to show to people. */
class HubException extends RuntimeException
{
    public static function unavailable(): self
    {
        return new self('We could not reach your Anysio account right now. Please try again in a minute.');
    }
}
