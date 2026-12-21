<?php

declare(strict_types=1);

namespace Fingerly;

/**
 * Why a group was not checked: `EventSignalGroup::$reason`, set only when the result is
 * {@see CheckResult::NOT_CHECKED}. The API can add reasons, so keep a default
 * branch; an unknown reason still arrives as its string.
 */
final class CheckReason
{
    /** The check needs this visitor's request history, and none could be read. */
    public const NO_HISTORY = 'no_history';

    /** The check needs a baseline the project is still learning. */
    public const LEARNING = 'learning';

    /** The evidence the check needs is not in this event's report. */
    public const NOT_IN_REPORT = 'not_in_report';

    /** Fingerly does not run this check on the event's platform yet. */
    public const NOT_SUPPORTED = 'not_supported';

    /** Every reason, in the order listed. */
    public const ALL = [self::NO_HISTORY, self::LEARNING, self::NOT_IN_REPORT, self::NOT_SUPPORTED];

    private function __construct() {}
}
