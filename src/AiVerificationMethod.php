<?php

declare(strict_types=1);

namespace Fingerly;

/**
 * Which check confirmed an AI agent's claimed identity:
 * `AiVerification::$method`. The API can add values, so keep a default branch.
 */
final class AiVerificationMethod
{
    /** The `signature` check. */
    public const SIGNATURE = 'signature';

    /** The `ip_list` check. */
    public const IP_LIST = 'ip_list';

    /** The `reverse_dns` check. */
    public const REVERSE_DNS = 'reverse_dns';

    /** No check confirmed it. */
    public const NONE = 'none';

    /** Every method, in the order listed. */
    public const ALL = [self::SIGNATURE, self::IP_LIST, self::REVERSE_DNS, self::NONE];

    private function __construct() {}
}
