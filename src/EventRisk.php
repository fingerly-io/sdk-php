<?php

declare(strict_types=1);

namespace Fingerly;

/**
 * An event's score, its level and the threshold that set the level:
 * `EventObject::$risk`, null on an unscored event.
 */
final class EventRisk
{
    /**
     * @param int      $score     the weighted sum of the signals that counted, 0 to 65,535
     * @param string   $level     `low`, `medium` or `high` against the project's threshold; see {@see SuspectLevel}
     * @param null|int $threshold the project's threshold the level was set against, 1 to 65,535. Null on an event
     *                            recorded before it was kept
     */
    public function __construct(
        public readonly int $score,
        public readonly string $level,
        public readonly ?int $threshold,
    ) {}

    /**
     * @param null|array<string, mixed> $member
     *
     * @throws ApiException if the member is not a risk this SDK can read
     *
     * @internal
     */
    public static function fromMember(?array $member, string $at): ?self
    {
        if (null === $member) {
            return null;
        }

        return new self(
            score: Json::requiredInt($member, 'score', $at),
            level: Json::requiredString($member, 'level', $at),
            threshold: Json::requiredNullableInt($member, 'threshold', $at),
        );
    }
}
