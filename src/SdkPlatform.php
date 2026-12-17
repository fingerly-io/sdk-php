<?php

declare(strict_types=1);

namespace Fingerly;

/**
 * The SDKs `Event::$sdkPlatform` can name. It is finer than the scoring
 * profile in `Event::$platform`: a Flutter app on iOS is scored as iOS.
 */
final class SdkPlatform
{
    /** The browser SDK, and the framework packages built on it. */
    public const WEB = 'web';

    /** The iOS SDK. */
    public const IOS = 'ios';

    /** The Android SDK. */
    public const ANDROID = 'android';

    /** React Native on iOS. */
    public const REACT_NATIVE_IOS = 'react-native-ios';

    /** React Native on Android. */
    public const REACT_NATIVE_ANDROID = 'react-native-android';

    /** Flutter on iOS. */
    public const FLUTTER_IOS = 'flutter-ios';

    /** Flutter on Android. */
    public const FLUTTER_ANDROID = 'flutter-android';

    /** Lynx on iOS. */
    public const LYNX_IOS = 'lynx-ios';

    /** Lynx on Android. */
    public const LYNX_ANDROID = 'lynx-android';

    /** Every value, in the order listed. */
    public const ALL = [
        self::WEB,
        self::IOS,
        self::ANDROID,
        self::REACT_NATIVE_IOS,
        self::REACT_NATIVE_ANDROID,
        self::FLUTTER_IOS,
        self::FLUTTER_ANDROID,
        self::LYNX_IOS,
        self::LYNX_ANDROID,
    ];

    private function __construct() {}
}
