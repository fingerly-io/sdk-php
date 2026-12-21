<?php

declare(strict_types=1);

namespace Fingerly;

/**
 * What kind of address an event came from: `EventNetwork::$anonymity`.
 *
 * `NONE` is an ordinary address. The field is null when the address could not
 * be classified, and stays a string, so a value the API adds later still
 * arrives.
 */
final class Anonymity
{
    public const TOR = 'tor';
    public const RELAY = 'relay';
    public const VPN = 'vpn';
    public const PROXY = 'proxy';
    public const HOSTING = 'hosting';
    public const NONE = 'none';

    /** Every value, in the order listed. */
    public const ALL = [self::TOR, self::RELAY, self::VPN, self::PROXY, self::HOSTING, self::NONE];

    private function __construct() {}
}
