<?php

declare(strict_types=1);

namespace Fingerly;

/**
 * What is known about the address an event came from:
 * `EventObject::$network`, null when the address was unusable.
 *
 * `$anonymity` is what the address is. `EventObject::$signals` is what
 * counted for the project. The two can differ: an address classified `vpn`
 * can leave the `vpn` group `not_found` when the project's weighting does not
 * use the signal behind it.
 */
final class EventNetwork
{
    /**
     * @param string             $ipNetwork the network the request came from: an IPv4 /24 or an IPv6 /40, such as
     *                                      `203.0.113.0/24`; the API never returns the address itself
     * @param null|EventAsn      $asn       the autonomous system announcing the address. Null when unknown
     * @param null|EventLocation $location  the country the address is in. Null when unknown
     * @param null|string        $anonymity `tor`, `relay`, `vpn`, `proxy`, `hosting`, or `none` for an ordinary
     *                                      address; see {@see Anonymity}. Null when the address could not be
     *                                      classified
     */
    public function __construct(
        public readonly string $ipNetwork,
        public readonly ?EventAsn $asn,
        public readonly ?EventLocation $location,
        public readonly ?string $anonymity,
    ) {}

    /**
     * @param null|array<string, mixed> $member
     *
     * @throws ApiException if the member is not a network this SDK can read
     *
     * @internal
     */
    public static function fromMember(?array $member, string $at): ?self
    {
        if (null === $member) {
            return null;
        }
        $asn = Json::requiredNullableObject($member, 'asn', $at);
        $asnAt = Json::path($at, 'asn');
        $location = Json::requiredNullableObject($member, 'location', $at);
        $locationAt = Json::path($at, 'location');

        return new self(
            ipNetwork: Json::requiredString($member, 'ip_network', $at),
            asn: null === $asn ? null : new EventAsn(
                number: Json::requiredInt($asn, 'number', $asnAt),
                name: Json::requiredNullableString($asn, 'name', $asnAt),
            ),
            location: null === $location ? null : new EventLocation(
                countryCode: Json::requiredString($location, 'country_code', $locationAt),
                countryName: Json::requiredString($location, 'country_name', $locationAt),
            ),
            anonymity: Json::requiredNullableString($member, 'anonymity', $at),
        );
    }
}
