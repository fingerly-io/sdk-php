<?php

declare(strict_types=1);

namespace Fingerly;

/**
 * The browsers `EventDeviceAgent::$name` can name. That field also names apps,
 * crawlers, AI agents and tools, so it is not a closed set: compare with
 * these and let any other value through.
 */
final class Browser
{
    /** Brave. */
    public const BRAVE = 'Brave';

    /** Chrome, and a browser that names itself nowhere, such as Vivaldi by default. */
    public const CHROME = 'Chrome';

    /** DuckDuckGo. */
    public const DUCKDUCKGO = 'DuckDuckGo';

    /** Edge. */
    public const EDGE = 'Edge';

    /** Firefox, and Tor Browser on Android, which presents itself as Firefox. */
    public const FIREFOX = 'Firefox';

    /** Opera. */
    public const OPERA = 'Opera';

    /** Safari. */
    public const SAFARI = 'Safari';

    /** Samsung Internet. */
    public const SAMSUNG_INTERNET = 'Samsung Internet';

    /** Tor Browser. Its version is that of the Firefox it is built on. */
    public const TOR_BROWSER = 'Tor Browser';

    /** Vivaldi, when its user lets it name itself. */
    public const VIVALDI = 'Vivaldi';

    /** Yandex Browser. */
    public const YANDEX_BROWSER = 'Yandex Browser';

    /** Every value, in the order listed. */
    public const ALL = [
        self::BRAVE,
        self::CHROME,
        self::DUCKDUCKGO,
        self::EDGE,
        self::FIREFOX,
        self::OPERA,
        self::SAFARI,
        self::SAMSUNG_INTERNET,
        self::TOR_BROWSER,
        self::VIVALDI,
        self::YANDEX_BROWSER,
    ];

    private function __construct() {}
}
