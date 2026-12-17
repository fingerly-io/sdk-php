<?php

declare(strict_types=1);

namespace Fingerly;

/**
 * Why identify requests were refused: the `reason` of an
 * `identification.refused` webhook.
 */
final class RefusalReason
{
    /** The key has expired. */
    public const EXPIRED_KEY = 'expired_key';

    /** The key was revoked. */
    public const REVOKED_KEY = 'revoked_key';

    /** The site is not among the key's allowed origins. */
    public const ORIGIN_NOT_ALLOWED = 'origin_not_allowed';

    /** A secret key was sent from a mobile app. */
    public const SECRET_KEY_IN_APP = 'secret_key_in_app';

    /** The production key names no app for the platform. */
    public const APP_NOT_CONFIGURED = 'app_not_configured';

    /** The app is not among the key's allowed apps. */
    public const APP_NOT_ALLOWED = 'app_not_allowed';

    /** The organization is suspended or closed. */
    public const ORGANIZATION_SUSPENDED = 'organization_suspended';

    /** Billing is blocked. */
    public const BILLING_BLOCKED = 'billing_blocked';

    /** The organization is out of credit. */
    public const NO_CREDIT = 'no_credit';

    /** A rate limit was exceeded; `scope` says which. */
    public const RATE_LIMITED = 'rate_limited';

    /** Every value, in the order listed. */
    public const ALL = [
        self::EXPIRED_KEY,
        self::REVOKED_KEY,
        self::ORIGIN_NOT_ALLOWED,
        self::SECRET_KEY_IN_APP,
        self::APP_NOT_CONFIGURED,
        self::APP_NOT_ALLOWED,
        self::ORGANIZATION_SUSPENDED,
        self::BILLING_BLOCKED,
        self::NO_CREDIT,
        self::RATE_LIMITED,
    ];

    private function __construct() {}
}
