<?php

declare(strict_types=1);

namespace Fingerly;

/**
 * An organization's billing status: `previous_status` and `current_status` of
 * a `billing.status_changed` webhook.
 */
final class BillingStatus
{
    /** No payment method on file. Traffic is paid from credit. */
    public const FREE = 'free';

    /** A payment method is on file. */
    public const ACTIVE = 'active';

    /** A payment failed. Traffic is still accepted. */
    public const PAST_DUE = 'past_due';

    /** Identify requests are refused. */
    public const BLOCKED = 'blocked';

    /** Every value, in the order listed. */
    public const ALL = [self::FREE, self::ACTIVE, self::PAST_DUE, self::BLOCKED];

    private function __construct() {}
}
