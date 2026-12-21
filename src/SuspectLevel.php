<?php

declare(strict_types=1);

namespace Fingerly;

/**
 * `EventRisk::$level`: the score, banded against the project's threshold.
 *
 * Each constant is the wire string itself, so
 * `SuspectLevel::HIGH === $event->risk?->level` compares strings.
 */
final class SuspectLevel
{
    public const LOW = 'low';
    public const MEDIUM = 'medium';
    public const HIGH = 'high';

    /** Every level, in the order listed. */
    public const ALL = [self::LOW, self::MEDIUM, self::HIGH];

    private function __construct() {}
}
