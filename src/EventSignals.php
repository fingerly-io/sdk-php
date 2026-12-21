<?php

declare(strict_types=1);

namespace Fingerly;

/**
 * Every signal group's answer on one event: `EventObject::$signals`, null on
 * an unscored event.
 *
 * One property per group this release knows, in the server's catalogue order.
 * A property is null when the event did not record that group: a group added
 * after the event, or an event recorded before groups were kept. A group the
 * server adds after this release is kept in {@see self::$others} under its
 * wire key, so it is not lost before an upgrade; {@see self::get()} reads
 * either kind.
 *
 * ```php
 * if (CheckResult::FOUND === $event->signals?->vpn?->result) {
 *     // A VPN counted on this event.
 * }
 * ```
 */
final class EventSignals
{
    /**
     * Each group key this release knows, mapped to the property that holds
     * it, in the server's catalogue order.
     */
    public const FIELDS = [
        Signal::TOR => 'tor',
        Signal::IOS_SIMULATOR => 'iosSimulator',
        Signal::MITM_ATTACK => 'mitmAttack',
        Signal::INSTRUMENTATION_DETECTED => 'instrumentationDetected',
        Signal::VIRTUAL_MACHINE => 'virtualMachine',
        Signal::REMOTE_CONTROL => 'remoteControl',
        Signal::DATACENTER_PROXY => 'datacenterProxy',
        Signal::IP_BLOCKLIST => 'ipBlocklist',
        Signal::ROOTED_DEVICE => 'rootedDevice',
        Signal::BOOTLOADER_UNLOCKED => 'bootloaderUnlocked',
        Signal::JAILBROKEN_DEVICE => 'jailbrokenDevice',
        Signal::ANDROID_EMULATOR => 'androidEmulator',
        Signal::CLONED_APP => 'clonedApp',
        Signal::BROWSER_TAMPERING => 'browserTampering',
        Signal::FINGERPRINT_SUPPRESSED => 'fingerprintSuppressed',
        Signal::IDENTITY_OBFUSCATED => 'identityObfuscated',
        Signal::DEVELOPER_TOOLS => 'developerTools',
        Signal::DEVICE_FARM => 'deviceFarm',
        Signal::BOT => 'bot',
        Signal::IP_REPUTATION => 'ipReputation',
        Signal::RESIDENTIAL_PROXY => 'residentialProxy',
        Signal::PRIVACY_SETTINGS => 'privacySettings',
        Signal::EMBEDDED_WEB_VIEW => 'embeddedWebView',
        Signal::HIGH_ACTIVITY => 'highActivity',
        Signal::LOCATION_SPOOFING => 'locationSpoofing',
        Signal::VPN => 'vpn',
        Signal::INCOGNITO_MODE => 'incognitoMode',
        Signal::ACTIVE_CALL => 'activeCall',
        Signal::ATTESTATION_MISSING => 'attestationMissing',
        Signal::ATTESTATION_FAILED => 'attestationFailed',
        Signal::DEVICE_INCONSISTENT => 'deviceInconsistent',
        Signal::REPORT_INCOMPLETE => 'reportIncomplete',
        Signal::CUSTOM_ROOT_CA => 'customRootCa',
        Signal::SECONDARY_USER_PROFILE => 'secondaryUserProfile',
        Signal::PRIVATE_PROFILE => 'privateProfile',
        Signal::NETWORK_ANOMALY => 'networkAnomaly',
    ];

    /**
     * @param array<string, EventSignalGroup> $others the answers for groups this release does not know, keyed by
     *                                                their wire key
     */
    public function __construct(
        public readonly ?EventSignalGroup $tor = null,
        public readonly ?EventSignalGroup $iosSimulator = null,
        public readonly ?EventSignalGroup $mitmAttack = null,
        public readonly ?EventSignalGroup $instrumentationDetected = null,
        public readonly ?EventSignalGroup $virtualMachine = null,
        public readonly ?EventSignalGroup $remoteControl = null,
        public readonly ?EventSignalGroup $datacenterProxy = null,
        public readonly ?EventSignalGroup $ipBlocklist = null,
        public readonly ?EventSignalGroup $rootedDevice = null,
        public readonly ?EventSignalGroup $bootloaderUnlocked = null,
        public readonly ?EventSignalGroup $jailbrokenDevice = null,
        public readonly ?EventSignalGroup $androidEmulator = null,
        public readonly ?EventSignalGroup $clonedApp = null,
        public readonly ?EventSignalGroup $browserTampering = null,
        public readonly ?EventSignalGroup $fingerprintSuppressed = null,
        public readonly ?EventSignalGroup $identityObfuscated = null,
        public readonly ?EventSignalGroup $developerTools = null,
        public readonly ?EventSignalGroup $deviceFarm = null,
        public readonly ?EventSignalGroup $bot = null,
        public readonly ?EventSignalGroup $ipReputation = null,
        public readonly ?EventSignalGroup $residentialProxy = null,
        public readonly ?EventSignalGroup $privacySettings = null,
        public readonly ?EventSignalGroup $embeddedWebView = null,
        public readonly ?EventSignalGroup $highActivity = null,
        public readonly ?EventSignalGroup $locationSpoofing = null,
        public readonly ?EventSignalGroup $vpn = null,
        public readonly ?EventSignalGroup $incognitoMode = null,
        public readonly ?EventSignalGroup $activeCall = null,
        public readonly ?EventSignalGroup $attestationMissing = null,
        public readonly ?EventSignalGroup $attestationFailed = null,
        public readonly ?EventSignalGroup $deviceInconsistent = null,
        public readonly ?EventSignalGroup $reportIncomplete = null,
        public readonly ?EventSignalGroup $customRootCa = null,
        public readonly ?EventSignalGroup $secondaryUserProfile = null,
        public readonly ?EventSignalGroup $privateProfile = null,
        public readonly ?EventSignalGroup $networkAnomaly = null,
        public readonly array $others = [],
    ) {}

    /**
     * The answer for one group by its wire key, such as `Signal::VPN`, whether
     * or not this release has a property for it; null when the event did not
     * record it.
     */
    public function get(string $group): ?EventSignalGroup
    {
        $property = self::FIELDS[$group] ?? null;
        if (null !== $property) {
            $entry = $this->{$property};

            return $entry instanceof EventSignalGroup ? $entry : null;
        }

        return $this->others[$group] ?? null;
    }

    /**
     * Every group the event recorded, keyed by group: the known groups in
     * catalogue order, then the others as they arrived.
     *
     * @return array<string, EventSignalGroup>
     */
    public function all(): array
    {
        $all = [];
        foreach (self::FIELDS as $group => $property) {
            $entry = $this->{$property};
            if ($entry instanceof EventSignalGroup) {
                $all[$group] = $entry;
            }
        }

        return $all + $this->others;
    }

    /**
     * Reads the `signals` member of an event. Every known group is a key,
     * null when the event did not record it; any other key is a group this
     * release does not know.
     *
     * @param null|array<string, mixed> $member
     *
     * @throws ApiException if a known group is missing or an entry is not a group entry
     *
     * @internal
     */
    public static function fromMember(?array $member, string $at): ?self
    {
        if (null === $member) {
            return null;
        }

        $known = [];
        foreach (self::FIELDS as $group => $property) {
            if (!array_key_exists($group, $member)) {
                throw new ApiException(200, 'invalid_response', ['field' => Json::path($at, $group)]);
            }
            $entry = $member[$group];
            $known[$property] = null === $entry ? null : EventSignalGroup::fromMember($entry, Json::path($at, $group));
        }

        $others = [];
        foreach ($member as $group => $entry) {
            $group = (string) $group;
            if (isset(self::FIELDS[$group]) || null === $entry) {
                continue;
            }
            $others[$group] = EventSignalGroup::fromMember($entry, Json::path($at, $group));
        }

        return new self(...$known, others: $others);
    }
}
