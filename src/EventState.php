<?php

declare(strict_types=1);

namespace Fingerly;

/**
 * `EventObject::$state`: enriched, or unavailable when the address could not
 * be looked up, with `EventObject::$stateReason` saying why.
 */
final class EventState
{
    public const ENRICHED = 'enriched';
    public const UNAVAILABLE = 'unavailable';

    /** Every state, in the order listed. */
    public const ALL = [self::ENRICHED, self::UNAVAILABLE];

    private function __construct() {}
}
