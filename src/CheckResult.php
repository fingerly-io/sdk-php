<?php

declare(strict_types=1);

namespace Fingerly;

/**
 * One group's answer on one event: `EventSignalGroup::$result`. The API can add values,
 * so keep a default branch.
 *
 * A string rather than a nullable boolean, because a null is falsy and would
 * read "not checked" as "not found".
 */
final class CheckResult
{
    /** At least one signal of the group counts: `EventSignalGroup::$fired` is not empty. */
    public const FOUND = 'found';

    /** The group ran and no signal of it counts. It does not prove absence. */
    public const NOT_FOUND = 'not_found';

    /** No signal of the group could run on this event; `EventSignalGroup::$reason` says why. */
    public const NOT_CHECKED = 'not_checked';

    /** Every result, in the order listed. */
    public const ALL = [self::FOUND, self::NOT_FOUND, self::NOT_CHECKED];

    private function __construct() {}
}
