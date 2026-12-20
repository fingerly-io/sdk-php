<?php

declare(strict_types=1);

namespace Fingerly;

/**
 * Each signal group's answer on one event: `Event::$checks`.
 *
 * One property per group this release knows, in the server's catalogue order,
 * each null when the event carries no answer for that group. A group the
 * server adds after this release is kept in {@see self::$others} under its
 * wire key, so it is not lost before an upgrade; {@see self::get()} reads
 * either kind.
 *
 * ```php
 * if (CheckResult::FOUND === $event->checks?->vpn?->result) {
 *     // A VPN was found.
 * }
 * ```
 */
final class Checks
{
    /**
     * Each group key this release knows, mapped to the property that holds
     * it, in the server's catalogue order.
     */
    public const FIELDS = [
        Signal::TOR => 'tor',
        Signal::IOS_SIMULATOR => 'iosSimulator',
        Signal::MITM_ATTACK => 'mitmAttack',
        Signal::FRIDA_DETECTED => 'fridaDetected',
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
     * @param array<string, Check> $others the answers for groups this release does not know, keyed by their wire key
     */
    public function __construct(
        public readonly ?Check $tor = null,
        public readonly ?Check $iosSimulator = null,
        public readonly ?Check $mitmAttack = null,
        public readonly ?Check $fridaDetected = null,
        public readonly ?Check $virtualMachine = null,
        public readonly ?Check $remoteControl = null,
        public readonly ?Check $datacenterProxy = null,
        public readonly ?Check $ipBlocklist = null,
        public readonly ?Check $rootedDevice = null,
        public readonly ?Check $bootloaderUnlocked = null,
        public readonly ?Check $jailbrokenDevice = null,
        public readonly ?Check $androidEmulator = null,
        public readonly ?Check $clonedApp = null,
        public readonly ?Check $browserTampering = null,
        public readonly ?Check $fingerprintSuppressed = null,
        public readonly ?Check $identityObfuscated = null,
        public readonly ?Check $developerTools = null,
        public readonly ?Check $deviceFarm = null,
        public readonly ?Check $bot = null,
        public readonly ?Check $ipReputation = null,
        public readonly ?Check $residentialProxy = null,
        public readonly ?Check $privacySettings = null,
        public readonly ?Check $embeddedWebView = null,
        public readonly ?Check $highActivity = null,
        public readonly ?Check $locationSpoofing = null,
        public readonly ?Check $vpn = null,
        public readonly ?Check $incognitoMode = null,
        public readonly ?Check $activeCall = null,
        public readonly ?Check $attestationMissing = null,
        public readonly ?Check $attestationFailed = null,
        public readonly ?Check $deviceInconsistent = null,
        public readonly ?Check $reportIncomplete = null,
        public readonly ?Check $customRootCa = null,
        public readonly ?Check $secondaryUserProfile = null,
        public readonly ?Check $privateProfile = null,
        public readonly ?Check $networkAnomaly = null,
        public readonly array $others = [],
    ) {}

    /**
     * The answer for one group by its wire key, such as `Signal::VPN`, whether
     * or not this release has a property for it; null when the event carries
     * no answer for it.
     */
    public function get(string $group): ?Check
    {
        $property = self::FIELDS[$group] ?? null;
        if (null !== $property) {
            $check = $this->{$property};

            return $check instanceof Check ? $check : null;
        }

        return $this->others[$group] ?? null;
    }

    /**
     * Every answer the event carries, keyed by group: the known groups in
     * catalogue order, then the others as they arrived.
     *
     * @return array<string, Check>
     */
    public function all(): array
    {
        $all = [];
        foreach (self::FIELDS as $group => $property) {
            $check = $this->{$property};
            if ($check instanceof Check) {
                $all[$group] = $check;
            }
        }

        return $all + $this->others;
    }

    /**
     * Reads the `checks` member of an event; null when it is absent, as on an
     * unscored event.
     *
     * @throws ApiException if `checks` or one of its entries is not an object
     *
     * @internal
     */
    public static function fromMember(mixed $member): ?self
    {
        if (null === $member) {
            return null;
        }
        if (!is_array($member) || ([] !== $member && array_is_list($member))) {
            throw new ApiException(200, 'invalid_response', ['field' => 'checks']);
        }

        $known = [];
        $others = [];
        foreach ($member as $group => $entry) {
            $group = (string) $group;
            $check = Check::fromMember($entry, $group);
            $property = self::FIELDS[$group] ?? null;
            if (null !== $property) {
                $known[$property] = $check;
            } else {
                $others[$group] = $check;
            }
        }

        return new self(...$known, others: $others);
    }
}
