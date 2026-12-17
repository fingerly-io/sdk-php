<?php

declare(strict_types=1);

namespace Fingerly;

/**
 * Which limit refused a request: `ApiException::getRateLimitScope()`, and the
 * `scope` of an `identification.refused` webhook for `rate_limited`.
 */
final class RateLimitScope
{
    /** The key's own limit. */
    public const KEY = 'key';

    /** The organization's limit. */
    public const ORGANIZATION = 'organization';

    /** The organization's limit on staging and development traffic together. */
    public const ORGANIZATION_NONPRODUCTION = 'organization_nonproduction';

    /** The share of the organization's limit that is kept for production. */
    public const ORGANIZATION_RESERVE = 'organization_reserve';

    /** The project's share of the organization's limit. */
    public const PROJECT_SHARE = 'project_share';

    /** One visitor address sending too fast with a public key. */
    public const ADDRESS = 'address';

    /** The organization's daily allowance, renewed at the next UTC day. Only agent sightings have one. */
    public const DAILY = 'daily';

    /** Every value, in the order listed. */
    public const ALL = [
        self::KEY,
        self::ORGANIZATION,
        self::ORGANIZATION_NONPRODUCTION,
        self::ORGANIZATION_RESERVE,
        self::PROJECT_SHARE,
        self::ADDRESS,
        self::DAILY,
    ];

    private function __construct() {}
}
