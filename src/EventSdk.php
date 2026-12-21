<?php

declare(strict_types=1);

namespace Fingerly;

/**
 * The SDK that sent a report and the key it used: `EventObject::$sdk`.
 *
 * Its platform is finer than `EventDevice::$platform`: a React Native app on
 * iOS reports `react-native-ios` here and is scored as `ios`.
 */
final class EventSdk
{
    /**
     * @param string $platform the SDK that sent the report, such as `web` or `react-native-ios`; see {@see SdkPlatform}
     * @param string $version  the SDK's version
     * @param string $keyId    the SDK key the report was sent with
     */
    public function __construct(
        public readonly string $platform,
        public readonly string $version,
        public readonly string $keyId,
    ) {}

    /**
     * @param array<string, mixed> $member
     *
     * @throws ApiException if the member is not an SDK this SDK can read
     *
     * @internal
     */
    public static function fromMember(array $member, string $at): self
    {
        return new self(
            platform: Json::requiredString($member, 'platform', $at),
            version: Json::requiredString($member, 'version', $at),
            keyId: Json::requiredString($member, 'key_id', $at),
        );
    }
}
