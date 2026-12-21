<?php

declare(strict_types=1);

namespace Fingerly\Tests;

use Fingerly\AiAgentId;
use Fingerly\AiProvider;
use Fingerly\AiPurpose;
use Fingerly\AiRuntime;
use Fingerly\AiVerificationMethod;
use Fingerly\AiVerificationResult;
use Fingerly\Anonymity;
use Fingerly\AttestationState;
use Fingerly\AttestationStatus;
use Fingerly\AttestSkippedReason;
use Fingerly\BillingStatus;
use Fingerly\Browser;
use Fingerly\CheckReason;
use Fingerly\CheckResult;
use Fingerly\Confidence;
use Fingerly\DeviceKind;
use Fingerly\Environment;
use Fingerly\EventObject;
use Fingerly\EventState;
use Fingerly\EventVerification;
use Fingerly\OperatingSystem;
use Fingerly\Platform;
use Fingerly\RateLimitScope;
use Fingerly\RefusalReason;
use Fingerly\RiskSource;
use Fingerly\SdkPlatform;
use Fingerly\Signal;
use Fingerly\StateReason;
use Fingerly\SuspectLevel;
use Fingerly\VerifyReason;
use Fingerly\VisitorKind;
use Fingerly\WebhookEnvironment;
use Fingerly\WebhookEventType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The named constants are the server's own wire strings. Each expected list
 * below is copied from the server's definitions, so a typo, a dropped value
 * or an invented one fails here rather than in a customer's comparison.
 *
 * @internal
 */
final class EnumsTest extends TestCase
{
    /**
     * @param class-string $class
     * @param list<string> $values
     */
    #[DataProvider('expected')]
    public function testAllListsExactlyTheServerValuesInOrder(string $class, array $values): void
    {
        self::assertSame($values, self::constant($class, 'ALL'));
    }

    /**
     * @param class-string $class
     * @param list<string> $values
     */
    #[DataProvider('expected')]
    public function testAllHoldsEveryConstantOnce(string $class, array $values): void
    {
        $declared = self::declared($class);
        $all = self::constant($class, 'ALL');
        self::assertIsArray($all);

        self::assertEqualsCanonicalizing(array_values($declared), $all);
        self::assertSame(array_values(array_unique($all)), $all);
    }

    /**
     * The name is the value, upper-cased with dots, hyphens and spaces as underscores, so a reader
     * can write the constant for any wire string they see.
     *
     * @param class-string $class
     * @param list<string> $values
     */
    #[DataProvider('expected')]
    public function testEachNameSpellsItsValue(string $class, array $values): void
    {
        foreach (self::declared($class) as $name => $value) {
            if ('OK' === $name) {
                self::assertSame('', $value);

                continue;
            }
            self::assertSame($name, strtoupper(str_replace(['.', '-', ' '], '_', $value)), $class.'::'.$name);
        }
    }

    /**
     * @param class-string $class
     * @param list<string> $values
     */
    #[DataProvider('expected')]
    public function testTheClassCannotBeInstantiated(string $class, array $values): void
    {
        $reflection = new \ReflectionClass($class);

        self::assertTrue($reflection->isFinal());
        self::assertFalse($reflection->isInstantiable());
    }

    /**
     * @return iterable<string, array{class-string, list<string>}>
     */
    public static function expected(): iterable
    {
        yield 'Signal' => [Signal::class, [
            'high_activity', 'tampering', 'device_farm', 'developer_tools', 'geo_mismatch',
            'device_inconsistent',
            'tor', 'proxy', 'residential_proxy', 'residential_proxy_low_confidence',
            'residential_proxy_medium_confidence', 'residential_proxy_high_confidence',
            'vpn_public', 'vpn_relay', 'vpn_mobile', 'vpn_os_mismatch',
            'vpn_low_confidence', 'vpn_medium_confidence', 'vpn_high_confidence',
            'ip_blocklist_email_spam', 'ip_blocklist_attack_source', 'ip_abuser', 'datacenter_ip',
            'bogon_ip', 'anycast_ip',
            'incognito', 'private_recurrence', 'bad_bot', 'ai_spoofed', 'automation', 'fetch_metadata_missing',
            'web_ticket_missing', 'web_ticket_invalid', 'antidetect_browser', 'virtual_machine',
            'fingerprint_suppressed', 'identity_obfuscated', 'privacy_settings', 'embedded_web_view',
            'remote_control',
            'emulator', 'root_apps', 'bootloader_unlocked', 'app_cloner', 'jailbreak', 'simulator',
            'instrumentation', 'mitm_attack',
            'active_call', 'attestation_missing', 'attestation_downgrade', 'repeated_reinstall',
            'device_activity_high', 'device_activity_very_high', 'play_device_integrity_failed',
            'play_app_unrecognized', 'attestation_failed', 'report_incomplete', 'probe_errors',
            'custom_root_ca', 'secondary_user_profile', 'private_profile',
            'datacenter_proxy', 'vpn', 'ip_blocklist', 'ip_reputation', 'network_anomaly',
            'location_spoofing', 'ios_simulator', 'android_emulator', 'jailbroken_device',
            'rooted_device', 'cloned_app', 'instrumentation_detected', 'browser_tampering', 'bot',
            'incognito_mode',
        ]];

        yield 'SuspectLevel' => [SuspectLevel::class, ['low', 'medium', 'high']];

        yield 'Confidence' => [Confidence::class, ['low', 'medium', 'high']];

        yield 'CheckResult' => [CheckResult::class, ['found', 'not_found', 'not_checked']];

        yield 'CheckReason' => [CheckReason::class, ['no_history', 'learning', 'not_in_report', 'not_supported']];

        yield 'AttestationState' => [AttestationState::class, ['attested', 'not_attested', 'failed']];

        yield 'AttestationStatus' => [AttestationStatus::class, ['verified', 'indeterminate', 'invalid', 'absent', 'unconfigured']];

        yield 'AttestSkippedReason' => [AttestSkippedReason::class, [
            'not_offered', 'unsupported', 'challenge_unavailable', 'key_error', 'timeout', 'backoff',
            'install_unavailable',
        ]];

        yield 'VerifyReason' => [VerifyReason::class, [
            '', 'not_found', 'too_old', 'tag_mismatch', 'unidentifiable', 'unscored', 'already_consumed',
        ]];

        yield 'WebhookEventType' => [WebhookEventType::class, [
            'identification.completed', 'identification.refused', 'visitor.suspect',
            'billing.status_changed', 'usage.daily_settled', 'webhook.test',
        ]];

        yield 'WebhookEnvironment' => [WebhookEnvironment::class, ['live', 'test']];

        yield 'EventState' => [EventState::class, ['pending', 'enriched', 'unavailable']];

        yield 'Environment' => [Environment::class, ['production', 'staging', 'development']];

        yield 'Platform' => [Platform::class, ['web', 'android', 'ios']];

        yield 'Anonymity' => [Anonymity::class, ['tor', 'relay', 'vpn', 'proxy', 'hosting', 'none']];

        yield 'StateReason' => [StateReason::class, [
            'no-ip-database', 'client-address-unusable', 'ip-database-not-loaded', 'ip-database-record-unreadable',
            'no-enricher-configured', 'unknown',
        ]];

        yield 'DeviceKind' => [DeviceKind::class, ['desktop', 'mobile', 'tablet', 'server']];

        yield 'Browser' => [Browser::class, ['Brave', 'Chrome', 'DuckDuckGo', 'Edge', 'Firefox', 'Opera', 'Safari', 'Samsung Internet', 'Tor Browser', 'Vivaldi', 'Yandex Browser']];

        yield 'OperatingSystem' => [OperatingSystem::class, ['Android', 'ChromeOS', 'iOS', 'Linux', 'macOS', 'Windows']];

        yield 'SdkPlatform' => [SdkPlatform::class, ['web', 'ios', 'android', 'react-native-ios', 'react-native-android', 'flutter-ios', 'flutter-android', 'lynx-ios', 'lynx-android']];

        yield 'RiskSource' => [RiskSource::class, ['key', 'organization', 'default']];

        yield 'RefusalReason' => [RefusalReason::class, ['expired_key', 'revoked_key', 'origin_not_allowed', 'secret_key_in_app', 'app_not_configured', 'app_not_allowed', 'organization_suspended', 'billing_blocked', 'no_credit', 'rate_limited']];

        yield 'RateLimitScope' => [RateLimitScope::class, ['key', 'organization', 'organization_nonproduction', 'organization_reserve', 'project_share', 'address', 'daily']];

        yield 'BillingStatus' => [BillingStatus::class, ['free', 'active', 'past_due', 'blocked']];

        yield 'VisitorKind' => [VisitorKind::class, ['human', 'ai_bot', 'automation', 'search_crawler', 'unknown']];

        yield 'AiAgentId' => [AiAgentId::class, [
            'gptbot', 'oai-searchbot', 'chatgpt-user', 'chatgpt-agent',
            'claude-agent', 'claude-user', 'claude-searchbot', 'claudebot', 'claude-web', 'anthropic-ai',
            'google-agent', 'google-notebooklm', 'gemini-deep-research', 'google-cloudvertexbot',
            'perplexity-user', 'perplexitybot',
            'meta-externalfetcher', 'meta-externalagent', 'meta-webindexer',
            'amzn-user', 'amzn-searchbot', 'amazonbot',
            'mistralai-user', 'duckassistbot', 'bytespider', 'ccbot', 'youbot', 'diffbot', 'cohere-ai',
            'timpibot', 'omgili', 'imagesiftbot', 'ai2bot', 'browserbase',
            'anchor-browser',
        ]];

        yield 'AiProvider' => [AiProvider::class, [
            'openai', 'anthropic', 'google', 'perplexity', 'meta', 'amazon', 'mistral-ai', 'duckduckgo',
            'bytedance', 'common-crawl', 'you-com', 'diffbot', 'cohere', 'timpi', 'webz-io', 'imagesift',
            'allen-institute-for-ai', 'browserbase', 'anchor-browser',
        ]];

        yield 'AiPurpose' => [AiPurpose::class, ['training', 'search', 'user_fetch', 'agent']];

        yield 'AiRuntime' => [AiRuntime::class, ['provider_cloud', 'hosted_browser', 'user_device']];

        yield 'AiVerificationMethod' => [AiVerificationMethod::class, ['signature', 'ip_list', 'reverse_dns', 'none']];

        yield 'AiVerificationResult' => [AiVerificationResult::class, ['pass', 'fail', 'not_attempted']];
    }

    public function testConstantsCompareIdenticalToDecodedFields(): void
    {
        $event = EventObject::fromArray(Fixtures::contractBody('event_web'));
        $bot = $event->signals?->get(Signal::BOT);
        self::assertNotNull($bot);

        self::assertSame(CheckResult::FOUND, $bot->result);
        self::assertSame(Signal::AUTOMATION, $bot->fired[0]->signal);
        self::assertSame(SuspectLevel::LOW, $event->risk?->level);
        self::assertSame(EventState::ENRICHED, $event->state);
        self::assertSame(Environment::PRODUCTION, $event->environment);
        self::assertSame(Platform::WEB, $event->device->platform);
        self::assertSame(SdkPlatform::WEB, $event->sdk->platform);
        self::assertSame(DeviceKind::DESKTOP, $event->device->kind);
        self::assertSame(OperatingSystem::MACOS, $event->device->os);
        self::assertSame(Browser::CHROME, $event->device->agent?->name);
        self::assertSame(Anonymity::NONE, $event->network?->anonymity);
        self::assertSame(VisitorKind::HUMAN, $event->visitor->kind);

        $unavailable = EventObject::fromArray(Fixtures::contractBody('event_unavailable'));
        self::assertSame(EventState::UNAVAILABLE, $unavailable->state);
        self::assertSame(StateReason::IP_DATABASE_NOT_LOADED, $unavailable->stateReason);
    }

    public function testAnUnknownValueArrivesUnchanged(): void
    {
        $body = Fixtures::contractBody('event_web');
        $body['state_reason'] = 'a_reason_added_later';
        $body['network']['anonymity'] = 'an_anonymity_added_later';
        $body['signals']['bot']['fired'][0]['signal'] = 'a_signal_added_later';
        $event = EventObject::fromArray($body);

        self::assertSame('a_reason_added_later', $event->stateReason);
        self::assertNotContains($event->stateReason, StateReason::ALL);
        self::assertSame('an_anonymity_added_later', $event->network?->anonymity);
        self::assertSame('a_signal_added_later', $event->signals?->bot?->fired[0]->signal);
        self::assertNotContains('a_signal_added_later', Signal::ALL);
    }

    public function testTheModelConstantsAreTheSameStrings(): void
    {
        self::assertSame(array_slice(VerifyReason::ALL, 1), EventVerification::REASONS);
        foreach (self::declared(EventVerification::class) as $name => $value) {
            if (str_starts_with($name, 'REASON_')) {
                self::assertSame(self::constant(VerifyReason::class, substr($name, 7)), $value);
            }
        }
    }

    /**
     * @param class-string $class
     *
     * @return array<string, string>
     */
    private static function declared(string $class): array
    {
        $constants = [];
        foreach ((new \ReflectionClass($class))->getReflectionConstants() as $constant) {
            $value = $constant->getValue();
            if (is_string($value)) {
                $constants[$constant->getName()] = $value;
            }
        }

        return $constants;
    }

    /**
     * @param class-string $class
     */
    private static function constant(string $class, string $name): mixed
    {
        return (new \ReflectionClassConstant($class, $name))->getValue();
    }
}
