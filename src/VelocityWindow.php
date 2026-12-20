<?php

declare(strict_types=1);

namespace Fingerly;

/**
 * Identification counts over three trailing windows, ending at the event.
 * The longer windows are counted in buckets, so each covers at least its
 * length and at most one bucket more.
 */
final class VelocityWindow
{
    /**
     * @param int $minutes5 identifications in the last 5 minutes
     * @param int $hours1   identifications in the last hour
     * @param int $hours24  identifications in the last 24 hours
     */
    public function __construct(
        public readonly int $minutes5,
        public readonly int $hours1,
        public readonly int $hours24,
    ) {}

    /**
     * @throws ApiException if the window is not an object of three counts
     *
     * @internal
     */
    public static function fromMember(mixed $member, string $field): ?self
    {
        if (null === $member) {
            return null;
        }
        if (!is_array($member)) {
            throw new ApiException(200, 'invalid_response', ['field' => $field]);
        }

        $counts = [];
        foreach (['minutes_5', 'hours_1', 'hours_24'] as $window) {
            $count = $member[$window] ?? null;
            if (!is_int($count) || $count < 0) {
                throw new ApiException(200, 'invalid_response', ['field' => $field.'.'.$window]);
            }
            $counts[] = $count;
        }

        return new self($counts[0], $counts[1], $counts[2]);
    }
}
