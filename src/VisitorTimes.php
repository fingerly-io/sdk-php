<?php

declare(strict_types=1);

namespace Fingerly;

/**
 * When the event's visitor was first and last seen: `Event::$visitor`.
 *
 * Visitors belong to a project, not to an environment or a platform, so a
 * staging visit can be the last seen time of a production event.
 */
final class VisitorTimes
{
    /**
     * @param \DateTimeImmutable      $firstSeenAt when this visitor ID was created in the project; exact
     * @param null|\DateTimeImmutable $lastSeenAt  the last time the visitor was identified before this event, exact
     *                                             within the last 25 hours and accurate to a day before that; null
     *                                             for a new visitor
     */
    public function __construct(
        public readonly \DateTimeImmutable $firstSeenAt,
        public readonly ?\DateTimeImmutable $lastSeenAt = null,
    ) {}

    /**
     * Reads the `visitor` member of an event; null when it is absent.
     *
     * @throws ApiException if `visitor` is not an object or a time cannot be read
     *
     * @internal
     */
    public static function fromMember(mixed $member): ?self
    {
        if (null === $member) {
            return null;
        }
        if (!is_array($member)) {
            throw new ApiException(200, 'invalid_response', ['field' => 'visitor']);
        }

        /** @var array<string, mixed> $member */
        $lastSeenAt = null;
        if (null !== ($member['last_seen_at'] ?? null)) {
            $lastSeenAt = self::time($member, 'last_seen_at');
        }

        return new self(
            firstSeenAt: self::time($member, 'first_seen_at'),
            lastSeenAt: $lastSeenAt,
        );
    }

    /**
     * @param array<string, mixed> $member
     *
     * @throws ApiException
     */
    private static function time(array $member, string $field): \DateTimeImmutable
    {
        try {
            return Json::timestamp($member, $field);
        } catch (ApiException) {
            throw new ApiException(200, 'invalid_response', ['field' => 'visitor.'.$field]);
        }
    }
}
