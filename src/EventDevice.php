<?php

declare(strict_types=1);

namespace Fingerly;

/** What a report came from: `EventObject::$device`. */
final class EventDevice
{
    /**
     * @param string                $platform what the report was scored as: `web`, `android` or `ios`; see {@see Platform}
     * @param null|string           $kind     `desktop`, `mobile`, `tablet` or `server` ({@see DeviceKind}). Null when unknown
     * @param null|string           $os       the operating system, without a release; see {@see OperatingSystem}. Null
     *                                        when unknown
     * @param null|EventDeviceAgent $agent    the browser or app that sent the report. Null when unknown
     */
    public function __construct(
        public readonly string $platform,
        public readonly ?string $kind,
        public readonly ?string $os,
        public readonly ?EventDeviceAgent $agent,
    ) {}

    /**
     * @param array<string, mixed> $member
     *
     * @throws ApiException if the member is not a device this SDK can read
     *
     * @internal
     */
    public static function fromMember(array $member, string $at): self
    {
        $agent = Json::requiredNullableObject($member, 'agent', $at);
        $agentAt = Json::path($at, 'agent');

        return new self(
            platform: Json::requiredString($member, 'platform', $at),
            kind: Json::requiredNullableString($member, 'kind', $at),
            os: Json::requiredNullableString($member, 'os', $at),
            agent: null === $agent ? null : new EventDeviceAgent(
                name: Json::requiredString($agent, 'name', $agentAt),
                version: Json::requiredNullableString($agent, 'version', $agentAt),
            ),
        );
    }
}
