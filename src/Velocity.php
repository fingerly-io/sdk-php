<?php

declare(strict_types=1);

namespace Fingerly;

/**
 * How often the event's subject and its address were identified recently:
 * `Event::$velocity`.
 *
 * Every count includes this event and is scoped to its project, environment
 * and platform.
 */
final class Velocity
{
    /**
     * @param null|VelocityWindow $events   identifications of this event's subject: the visitor on the web, the
     *                                      install in an app; null when the event has no subject
     * @param null|VelocityWindow $ipEvents identifications from this event's address, by any subject; null when
     *                                      unknown
     */
    public function __construct(
        public readonly ?VelocityWindow $events = null,
        public readonly ?VelocityWindow $ipEvents = null,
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
        );
    }
}
