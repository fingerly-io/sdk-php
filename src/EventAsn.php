<?php

declare(strict_types=1);

namespace Fingerly;

/** The autonomous system an address belongs to: `EventNetwork::$asn`. */
final class EventAsn
{
    /**
     * @param int         $number the AS number, such as `3320`
     * @param null|string $name   the network's name, such as a carrier or a hosting provider. Null when unknown
     */
    public function __construct(
        public readonly int $number,
        public readonly ?string $name,
    ) {}
}
