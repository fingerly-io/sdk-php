<?php

declare(strict_types=1);

namespace Fingerly;

/**
 * Whether an AI agent's claimed identity was confirmed:
 * `AiVerification::$result`. The API can add values, so keep a default branch.
 */
final class AiVerificationResult
{
    /** Confirmed to come from the operator it names. */
    public const PASS = 'pass';

    /** The name is borrowed: the request did not come from that operator. */
    public const FAIL = 'fail';

    /** It could not be confirmed; the name is only the client's claim. */
    public const NOT_ATTEMPTED = 'not_attempted';

    /** Every result, in the order listed. */
    public const ALL = [self::PASS, self::FAIL, self::NOT_ATTEMPTED];

    private function __construct() {}
}
