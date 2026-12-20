<?php

declare(strict_types=1);

namespace Fingerly;

/**
 * How often the event's subject and its address were identified recently, and
 * how many networks and countries the subject came from: `Event::$velocity`.
 *
 * Every count includes this event and is scoped to its project, environment
 * and platform.
 */
final class Velocity
{
    /**
     * @param null|VelocityWindow $events            identifications of this event's subject: the visitor on the web,
     *                                               the install in an app; null when the event has no subject
     * @param null|VelocityWindow $ipEvents          identifications from this event's address, by any subject; null
     *                                               when unknown
     * @param null|VelocityWindow $distinctNetworks  distinct networks (an IPv4 /24 or an IPv6 /40) this event's
     *                                               subject came from, exact to the minute; at most 48, meaning 48
     *                                               or more, and can rarely be one low; null when unknown
     * @param null|VelocityWindow $distinctCountries distinct countries this event's subject came from, exact to the
     *                                               minute; at most 16, meaning 16 or more; null when unknown
     */
    public function __construct(
        public readonly ?VelocityWindow $events = null,
        public readonly ?VelocityWindow $ipEvents = null,
        public readonly ?VelocityWindow $distinctNetworks = null,
        public readonly ?VelocityWindow $distinctCountries = null,
    ) {}

    /**
     * Reads the `velocity` member of an event; null when it is absent.
     *
     * @throws ApiException if `velocity` or a window is not an object
     *
     * @internal
     */
    public static function fromMember(mixed $member): ?self
    {
        if (null === $member) {
            return null;
        }
        if (!is_array($member)) {
            throw new ApiException(200, 'invalid_response', ['field' => 'velocity']);
        }

        return new self(
            events: VelocityWindow::fromMember($member['events'] ?? null, 'velocity.events'),
            ipEvents: VelocityWindow::fromMember($member['ip_events'] ?? null, 'velocity.ip_events'),
            distinctNetworks: VelocityWindow::fromMember($member['distinct_networks'] ?? null, 'velocity.distinct_networks'),
            distinctCountries: VelocityWindow::fromMember($member['distinct_countries'] ?? null, 'velocity.distinct_countries'),
        );
    }
}
