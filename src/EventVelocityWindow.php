<?php

declare(strict_types=1);

namespace Fingerly;

/**
 * The four counts of one window of {@see EventVelocity}. Each is null when it
 * was not counted, and never null as zero: the event itself is always one of
 * a counted window.
 */
final class EventVelocityWindow
{
    /**
     * @param null|int $events            identifications of this visitor. Null when the visitor is not identifiable
     *                                    or nothing was counted
     * @param null|int $ipEvents          identifications from this address, by anyone. Null when the event has no
     *                                    network or nothing was counted
     * @param null|int $distinctNetworks  networks (an IPv4 /24 or an IPv6 /40) this visitor was seen from
     * @param null|int $distinctCountries countries this visitor was seen from
     */
    public function __construct(
        public readonly ?int $events,
        public readonly ?int $ipEvents,
        public readonly ?int $distinctNetworks,
        public readonly ?int $distinctCountries,
    ) {}
}
