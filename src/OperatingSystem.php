<?php

declare(strict_types=1);

namespace Fingerly;

/**
 * The operating systems `EventDevice::$os` can name, without a release.
 */
final class OperatingSystem
{
    /** Android. */
    public const ANDROID = 'Android';

    /** ChromeOS. */
    public const CHROMEOS = 'ChromeOS';

    /** iOS and iPadOS. */
    public const IOS = 'iOS';

    /** Linux. */
    public const LINUX = 'Linux';

    /** macOS. An iPad asking for desktop sites also says macOS. */
    public const MACOS = 'macOS';

    /** Windows. */
    public const WINDOWS = 'Windows';

    /** Every value, in the order listed. */
    public const ALL = [
        self::ANDROID,
        self::CHROMEOS,
        self::IOS,
        self::LINUX,
        self::MACOS,
        self::WINDOWS,
    ];

    private function __construct() {}
}
