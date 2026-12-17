<?php

declare(strict_types=1);

namespace Fingerly;

/**
 * Which risk profile scored an event: the `source` of an archived document's
 * `risk`.
 */
final class RiskSource
{
    /** The SDK key's own profile. */
    public const KEY = 'key';

    /** The organization's profile. */
    public const ORGANIZATION = 'organization';

    /** The weights the platform ships with. */
    public const DEFAULT = 'default';

    /** Every value, in the order listed. */
    public const ALL = [self::KEY, self::ORGANIZATION, self::DEFAULT];

    private function __construct() {}
}
