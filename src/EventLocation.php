<?php

declare(strict_types=1);

namespace Fingerly;

/** The country an address is in: `EventNetwork::$location`. */
final class EventLocation
{
    /**
     * @param string $countryCode the ISO 3166-1 alpha-2 country code, such as `DE`
     * @param string $countryName the country's English name
     */
    public function __construct(
        public readonly string $countryCode,
        public readonly string $countryName,
    ) {}
}
