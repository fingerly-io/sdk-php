<?php

declare(strict_types=1);

namespace Fingerly;

/**
 * How often this visitor and this address were identified, over three windows
 * that each end with the event and include it: `EventObject::$velocity`, null
 * when nothing was counted.
 */
final class EventVelocity
{
    /**
     * @param EventVelocityWindow $minutes5 the 5 minutes up to and including this event
     * @param EventVelocityWindow $hours1   the hour up to and including this event
     * @param EventVelocityWindow $hours24  the 24 hours up to and including this event
     */
    public function __construct(
        public readonly EventVelocityWindow $minutes5,
        public readonly EventVelocityWindow $hours1,
        public readonly EventVelocityWindow $hours24,
    ) {}

    /**
     * @param null|array<string, mixed> $member
     *
     * @throws ApiException if the member is not a velocity this SDK can read
     *
     * @internal
     */
    public static function fromMember(?array $member, string $at): ?self
    {
        if (null === $member) {
            return null;
        }

        return new self(
            minutes5: self::window($member, 'minutes_5', $at),
            hours1: self::window($member, 'hours_1', $at),
            hours24: self::window($member, 'hours_24', $at),
        );
    }

    /**
     * @param array<string, mixed> $member
     *
     * @throws ApiException
     */
    private static function window(array $member, string $field, string $at): EventVelocityWindow
    {
        $window = Json::requiredObject($member, $field, $at);
        $windowAt = Json::path($at, $field);

        return new EventVelocityWindow(
            events: Json::requiredNullableInt($window, 'events', $windowAt),
            ipEvents: Json::requiredNullableInt($window, 'ip_events', $windowAt),
            distinctNetworks: Json::requiredNullableInt($window, 'distinct_networks', $windowAt),
            distinctCountries: Json::requiredNullableInt($window, 'distinct_countries', $windowAt),
        );
    }
}
