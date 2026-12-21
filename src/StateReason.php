<?php

declare(strict_types=1);

namespace Fingerly;

/**
 * Why an event is unavailable: `EventObject::$stateReason`, null when the
 * state is {@see EventState::ENRICHED}. The API can add values, so keep a
 * default branch.
 */
final class StateReason
{
    public const NO_IP_DATABASE = 'no-ip-database';
    public const CLIENT_ADDRESS_UNUSABLE = 'client-address-unusable';
    public const IP_DATABASE_NOT_LOADED = 'ip-database-not-loaded';
    public const IP_DATABASE_RECORD_UNREADABLE = 'ip-database-record-unreadable';
    public const NO_ENRICHER_CONFIGURED = 'no-enricher-configured';
    public const UNKNOWN = 'unknown';

    /** Every reason, in the order listed. */
    public const ALL = [
        self::NO_IP_DATABASE,
        self::CLIENT_ADDRESS_UNUSABLE,
        self::IP_DATABASE_NOT_LOADED,
        self::IP_DATABASE_RECORD_UNREADABLE,
        self::NO_ENRICHER_CONFIGURED,
        self::UNKNOWN,
    ];

    private function __construct() {}
}
