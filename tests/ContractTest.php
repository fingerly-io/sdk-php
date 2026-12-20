<?php

declare(strict_types=1);

namespace Fingerly\Tests;

use Fingerly\AiAgentId;
use Fingerly\AiProvider;
use Fingerly\AiPurpose;
use Fingerly\AiRuntime;
use Fingerly\AiVerificationMethod;
use Fingerly\AiVerificationResult;
use Fingerly\ApiException;
use Fingerly\Check;
use Fingerly\CheckReason;
use Fingerly\CheckResult;
use Fingerly\Checks;
use Fingerly\Client;
use Fingerly\Confidence;
use Fingerly\EventTrigger;
use Fingerly\Signal;
use Fingerly\VisitorKind;
use Fingerly\Webhook;
use PHPUnit\Framework\TestCase;

/**
 * The SDK against the server's own contract fixtures.
 *
 * The vendored snapshot in `contract/` makes these tests independent of
 * sibling repositories. Refresh it with `composer contract:sync`.
 *
 * @internal
 */
final class ContractTest extends TestCase
{
    private ?TestServer $server = null;

    protected function tearDown(): void
    {
        $this->server?->stop();
        $this->server = null;
    }

    /**
     * The snapshot must be the one the server recorded, or the tests below
     * prove nothing about the real contract.
     */
    public function testTheSnapshotMatchesItsManifest(): void
    {
        $manifest = self::json('manifest.json');
        self::assertIsArray($manifest['files'] ?? null);
        self::assertNotEmpty($manifest['files'], 'the manifest records no files');

        foreach ($manifest['files'] as $name => $expected) {
            $path = self::contractDir().'/'.$name;
            self::assertFileExists($path);
            self::assertSame(
                $expected,
                hash_file('sha256', $path),
                $name.' is stale; run `composer contract:sync`',
            );
        }
    }

    public function testReadsEveryEventFixture(): void
    {
        $fixtures = self::fixturesFor('SDKEventOut');
        self::assertNotEmpty($fixtures, 'the snapshot records no event fixtures');

        foreach ($fixtures as $fixture) {
            $this->serve($fixture);
            $event = $this->client()->events->get('req_1');
            $body = $fixture['body'];

            self::assertSame($body['request_id'], $event->requestId, $fixture['name']);
            self::assertSame($body['visitor_id'], $event->visitorId, $fixture['name']);
            self::assertSame($body['project_id'] ?? null, $event->projectId, $fixture['name']);

            // A fixture without a score must not decode as zero.
            if (!array_key_exists('suspect_score', $body) || null === $body['suspect_score']) {
                self::assertFalse($event->isScored(), $fixture['name'].' decoded an unscored event as a number');
                self::assertNull($event->suspectScore, $fixture['name']);
            } else {
                self::assertSame($body['suspect_score'], $event->suspectScore, $fixture['name']);
            }

            // The archived submission stays opaque rather than becoming a
            // second public contract.
            self::assertSame(
                isset($body['document']),
                null !== $event->document,
                $fixture['name'],
            );
            // Whatever this build did not model is still reachable.
            self::assertSame($body, $event->raw, $fixture['name']);

            self::assertSame($body['visitor_kind'] ?? null, $event->visitorKind, $fixture['name']);
            // ai is absent on every row that is not an AI agent.
            self::assertSame(isset($body['ai']), null !== $event->ai, $fixture['name']);
            // checks, visitor and velocity are optional: absent stays null.
            self::assertSame(isset($body['checks']), null !== $event->checks, $fixture['name']);
            self::assertSame(isset($body['visitor']), null !== $event->visitor, $fixture['name']);
            self::assertSame(isset($body['velocity']), null !== $event->velocity, $fixture['name']);
        }
    }

    public function testReadsTheAiAgentFixture(): void
    {
        $this->serve(self::fixtureNamed('ai_agent'));
        $event = $this->client()->events->get('req_1');

        self::assertSame(VisitorKind::AI_BOT, $event->visitorKind);
        self::assertNotNull($event->ai);
        self::assertSame(AiAgentId::CHATGPT_USER, $event->ai->id);
        self::assertSame('ChatGPT-User', $event->ai->name);
        self::assertSame(AiProvider::OPENAI, $event->ai->provider);
        self::assertSame('OpenAI', $event->ai->providerName);
        self::assertSame(AiPurpose::USER_FETCH, $event->ai->purpose);
        self::assertSame(AiRuntime::PROVIDER_CLOUD, $event->ai->runtime);
        self::assertTrue($event->ai->declared);
        self::assertSame(AiVerificationMethod::NONE, $event->ai->verification->method);
        self::assertSame(AiVerificationResult::NOT_ATTEMPTED, $event->ai->verification->result);
    }

    /**
     * An agent that did not name itself carries no identifier and no
     * provider identifier, only the display text.
     */
    public function testReadsAnUndeclaredAgentWithoutIdOrProvider(): void
    {
        $fixture = self::fixtureNamed('ai_agent');
        unset($fixture['body']['ai']['id'], $fixture['body']['ai']['provider']);
        $fixture['body']['ai']['name'] = 'AI agent';
        $fixture['body']['ai']['provider_name'] = 'Unknown';
        $fixture['body']['ai']['runtime'] = AiRuntime::USER_DEVICE;
        $fixture['body']['ai']['declared'] = false;
        $this->serve($fixture);

        $event = $this->client()->events->get('req_1');

        self::assertNotNull($event->ai);
        self::assertNull($event->ai->id);
        self::assertNull($event->ai->provider);
        self::assertSame('AI agent', $event->ai->name);
        self::assertSame('Unknown', $event->ai->providerName);
        self::assertFalse($event->ai->declared);
    }

    /**
     * The agent and provider constants are exactly the closed sets the
     * contract declares, in its order, so an agent the server adds turns this
     * red until its constant exists.
     */
    public function testAiIdentifierConstantsMatchTheContract(): void
    {
        $openApi = self::json('openapi.json');
        $agent = $openApi['components']['schemas']['AIAgentOut']['properties'] ?? null;
        self::assertIsArray($agent);

        self::assertSame($agent['id']['enum'] ?? null, AiAgentId::ALL);
        self::assertSame($agent['provider']['enum'] ?? null, AiProvider::ALL);

        $filters = [];
        foreach ($openApi['paths']['/api/v1/events']['get']['parameters'] ?? [] as $parameter) {
            $filters[$parameter['name']] = $parameter['schema']['enum'] ?? null;
        }
        self::assertSame($filters['ai_agent'] ?? null, AiAgentId::ALL);
        self::assertSame($filters['ai_provider'] ?? null, AiProvider::ALL);
    }

    public function testReadsAnEventWithoutAi(): void
    {
        $fixture = self::fixtureNamed('event');
        self::assertArrayNotHasKey('ai', $fixture['body']);

        $this->serve($fixture);

        self::assertNull($this->client()->events->get('req_1')->ai);
    }

    public function testReadsAiValuesThisSdkDoesNotKnow(): void
    {
        $fixture = self::fixtureNamed('ai_agent');
        $fixture['body']['visitor_kind'] = 'future_kind';
        $fixture['body']['ai']['id'] = 'future-agent';
        $fixture['body']['ai']['provider'] = 'future-provider';
        $fixture['body']['ai']['purpose'] = 'future_purpose';
        $fixture['body']['ai']['runtime'] = 'future_runtime';
        $fixture['body']['ai']['verification'] = ['method' => 'future_method', 'result' => 'future_result'];
        $this->serve($fixture);

        $event = $this->client()->events->get('req_1');

        self::assertSame('future_kind', $event->visitorKind);
        self::assertNotNull($event->ai);
        self::assertSame('future-agent', $event->ai->id);
        self::assertSame('future-provider', $event->ai->provider);
        self::assertSame('future_purpose', $event->ai->purpose);
        self::assertSame('future_runtime', $event->ai->runtime);
        self::assertSame('future_method', $event->ai->verification->method);
        self::assertSame('future_result', $event->ai->verification->result);
    }

    public function testReadsEveryPageFixture(): void
    {
        $fixtures = self::fixturesFor('SDKEventsOut');
        self::assertNotEmpty($fixtures, 'the snapshot records no page fixtures');

        foreach ($fixtures as $fixture) {
            $this->serve($fixture);
            $page = $this->client()->events->list();
            $body = $fixture['body'];

            self::assertSame($body['page'], $page->page, $fixture['name']);
            self::assertSame($body['page_size'], $page->pageSize, $fixture['name']);
            self::assertCount(count($body['rows']), $page->rows, $fixture['name']);

            foreach ($page->rows as $index => $row) {
                self::assertSame($body['rows'][$index]['request_id'], $row->requestId, $fixture['name']);
                self::assertSame($body['rows'][$index]['project_id'] ?? null, $row->projectId, $fixture['name']);
            }
        }
    }

    public function testMapsEveryErrorFixture(): void
    {
        $fixtures = self::fixturesFor('ErrorResponse');
        self::assertNotEmpty($fixtures, 'the snapshot records no error fixtures');

        foreach ($fixtures as $fixture) {
            $this->serve($fixture);

            try {
                $this->client()->events->get('req_1');
                self::fail($fixture['name'].' should have failed');
            } catch (ApiException $e) {
                self::assertSame($fixture['status'], $e->getStatus(), $fixture['name']);
                self::assertSame($fixture['body']['error']['code'] ?? null, $e->getErrorCode(), $fixture['name']);
                self::assertSame($fixture['body']['request_id'] ?? null, $e->getRequestId(), $fixture['name']);
            }
        }
    }

    /**
     * The retryable failure is recognised from the fixture the server records
     * for it, not from a status alone.
     */
    public function testRecognisesTheNotFoundFixtureAsRetryable(): void
    {
        $found = null;
        foreach (self::fixturesFor('ErrorResponse') as $fixture) {
            if (404 === $fixture['status']) {
                $found = $fixture;

                break;
            }
        }
        self::assertNotNull($found, 'the snapshot records no 404 fixture');

        $this->serve($found);

        try {
            $this->client()->events->get('req_1');
            self::fail('the read should have failed');
        } catch (ApiException $e) {
            self::assertTrue($e->isEventNotFound());
        }
    }

    public function testVerifiesEveryWebhookFixture(): void
    {
        $webhooks = self::json('fixtures.json')['webhooks'];
        self::assertNotEmpty($webhooks, 'the snapshot records no webhook fixtures');

        foreach ($webhooks as $fixture) {
            // Verify each delivery at the instant it was signed.
            $signedAt = (new \DateTimeImmutable())->setTimestamp((int) $fixture['timestamp']);
            self::assertSame($fixture['valid'], Webhook::verify(
                secret: $fixture['secret'],
                payload: $fixture['payload'],
                timestamp: $fixture['timestamp'],
                signature: $fixture['signature'],
                now: $signedAt,
            ), $fixture['name']);
        }

        // The same fixture, past the replay window, must be refused.
        $valid = null;
        foreach ($webhooks as $fixture) {
            if (true === $fixture['valid']) {
                $valid = $fixture;

                break;
            }
        }
        self::assertNotNull($valid, 'the snapshot records no valid webhook');

        $stale = (new \DateTimeImmutable())->setTimestamp((int) $valid['timestamp'] + 301);
        $arguments = [
            'secret' => $valid['secret'],
            'payload' => $valid['payload'],
            'timestamp' => $valid['timestamp'],
            'signature' => $valid['signature'],
            'now' => $stale,
        ];
        self::assertFalse(Webhook::verify(...$arguments), 'a stale delivery was accepted');
        // And it is accepted again with a window wide enough to cover it.
        self::assertTrue(Webhook::verify(...$arguments + ['tolerance' => 600]));
    }

    public function testOpenApiRetiresSupplementAndDeferredToken(): void
    {
        $openApi = self::json('openapi.json');
        self::assertIsArray($openApi['paths'] ?? null);
        self::assertArrayHasKey('/api/v1/ingest', $openApi['paths']);
        foreach (array_keys($openApi['paths']) as $route) {
            self::assertStringNotContainsString('supplement', (string) $route);
        }

        $schemas = $openApi['components']['schemas'] ?? [];
        self::assertIsArray($schemas);
        self::assertArrayNotHasKey('SupplementOut', $schemas);
        $identifyProps = $schemas['IdentifyOut']['properties'] ?? [];
        self::assertIsArray($identifyProps);
        self::assertArrayNotHasKey('deferred_token', $identifyProps);
        $eventProps = $schemas['SDKEventOut']['properties'] ?? [];
        self::assertIsArray($eventProps);
        self::assertArrayHasKey('reason', $eventProps);
    }

    public function testDecodesUnidentifiableEventAndAllV3TriggerSignals(): void
    {
        self::assertSame('attestation_downgrade', EventTrigger::SIGNAL_ATTESTATION_DOWNGRADE);
        self::assertSame('probe_errors', EventTrigger::SIGNAL_PROBE_ERRORS);
        self::assertSame('fetch_metadata_missing', EventTrigger::SIGNAL_FETCH_METADATA_MISSING);
        self::assertContains(EventTrigger::SIGNAL_ATTESTATION_DOWNGRADE, EventTrigger::V3_SIGNALS);
        self::assertContains(EventTrigger::SIGNAL_PROBE_ERRORS, EventTrigger::V3_SIGNALS);
        self::assertContains(EventTrigger::SIGNAL_FETCH_METADATA_MISSING, EventTrigger::V3_SIGNALS);
        self::assertSame('web_ticket_missing', EventTrigger::SIGNAL_WEB_TICKET_MISSING);
        self::assertSame('web_ticket_invalid', EventTrigger::SIGNAL_WEB_TICKET_INVALID);
        self::assertContains(EventTrigger::SIGNAL_WEB_TICKET_MISSING, EventTrigger::V3_SIGNALS);
        self::assertContains(EventTrigger::SIGNAL_WEB_TICKET_INVALID, EventTrigger::V3_SIGNALS);

        $triggers = [];
        foreach (EventTrigger::V3_SIGNALS as $signal) {
            $triggers[] = [
                'signal' => $signal,
                'weight' => 15,
                'confidence' => 'high',
            ];
        }

        $this->serve([
            'status' => 200,
            'body' => [
                'request_id' => '0199a963-e400-7000-8000-000000000099',
                'visitor_id' => '',
                'occurred_at' => '2026-09-17T12:00:00Z',
                'state' => 'unavailable',
                'reason' => 'enrichment_unavailable',
                'environment' => 'production',
                'platform' => 'android',
                'sdk_platform' => 'android',
                'sdk_version' => '0.3.0',
                'suspect_score' => 75,
                'suspect_level' => 'high',
                'triggers' => $triggers,
                'has_document' => false,
            ],
        ]);

        $event = $this->client()->events->get('0199a963-e400-7000-8000-000000000099');

        self::assertSame('', $event->visitorId);
        self::assertSame('unavailable', $event->state);
        self::assertSame('enrichment_unavailable', $event->reason);
        self::assertSame(
            EventTrigger::V3_SIGNALS,
            array_map(static fn (EventTrigger $t): string => $t->signal, $event->triggers),
        );
    }

    public function testReadsTheChecksFixture(): void
    {
        $this->serve(self::fixtureNamed('event_checks'));
        $event = $this->client()->events->get('req_1');

        $checks = $event->checks;
        self::assertNotNull($checks);
        self::assertSame([], $checks->others);

        self::assertEquals(new Check(CheckResult::NOT_FOUND), $checks->tor);
        self::assertEquals(new Check(CheckResult::NOT_FOUND, partial: true), $checks->residentialProxy);
        self::assertEquals(new Check(CheckResult::FOUND, confidence: Confidence::HIGH), $checks->vpn);
        self::assertEquals(new Check(CheckResult::NOT_CHECKED, reason: CheckReason::NO_HISTORY), $checks->deviceFarm);
        self::assertEquals(new Check(CheckResult::NOT_CHECKED, reason: CheckReason::NOT_IN_REPORT), $checks->browserTampering);
        self::assertEquals(new Check(CheckResult::NOT_CHECKED, reason: CheckReason::NOT_SUPPORTED), $checks->developerTools);
        self::assertEquals(new Check(CheckResult::NOT_CHECKED, reason: CheckReason::LEARNING), $checks->highActivity);
        // A group the event carries no answer for stays null.
        self::assertNull($checks->bot);
        self::assertNull($checks->get(Signal::BOT));
        self::assertSame($checks->vpn, $checks->get(Signal::VPN));
        self::assertSame(
            [Signal::TOR, Signal::BROWSER_TAMPERING, Signal::DEVELOPER_TOOLS, Signal::DEVICE_FARM,
                Signal::RESIDENTIAL_PROXY, Signal::HIGH_ACTIVITY, Signal::VPN],
            array_keys($checks->all()),
        );

        $visitor = $event->visitor;
        self::assertNotNull($visitor);
        self::assertSame('2026-09-15T08:30:00.123+00:00', $visitor->firstSeenAt->format('Y-m-d\TH:i:s.vP'));
        self::assertNotNull($visitor->lastSeenAt);
        self::assertSame('2026-09-17T11:00:00.000+00:00', $visitor->lastSeenAt->format('Y-m-d\TH:i:s.vP'));

        $velocity = $event->velocity;
        self::assertNotNull($velocity);
        self::assertNotNull($velocity->events);
        self::assertSame([1, 3, 12], [$velocity->events->minutes5, $velocity->events->hours1, $velocity->events->hours24]);
        self::assertNotNull($velocity->ipEvents);
        self::assertSame([2, 7, 40], [$velocity->ipEvents->minutes5, $velocity->ipEvents->hours1, $velocity->ipEvents->hours24]);
        self::assertNotNull($velocity->distinctNetworks);
        self::assertSame([1, 2, 3], [$velocity->distinctNetworks->minutes5, $velocity->distinctNetworks->hours1, $velocity->distinctNetworks->hours24]);
        self::assertNotNull($velocity->distinctCountries);
        self::assertSame([1, 1, 2], [$velocity->distinctCountries->minutes5, $velocity->distinctCountries->hours1, $velocity->distinctCountries->hours24]);

        self::assertEquals(
            [
                new EventTrigger(Signal::VPN_PUBLIC, 20, Confidence::HIGH, Signal::VPN),
                new EventTrigger(Signal::VPN_MOBILE, 10, Confidence::MEDIUM, Signal::VPN),
            ],
            $event->triggers,
        );
    }

    /**
     * One typed property per group the server scores, keyed by the same wire
     * keys, so a group the server adds fails here until this SDK names it.
     */
    public function testChecksFieldsAreExactlyTheServerGroups(): void
    {
        $groups = self::json('fixtures.json')['groups'];
        self::assertIsArray($groups);
        self::assertCount(36, $groups);

        self::assertEqualsCanonicalizing($groups, array_keys(Checks::FIELDS));
        self::assertSame($groups, array_keys(Checks::FIELDS), 'Checks::FIELDS is not in catalogue order');
        self::assertSame([], array_values(array_diff($groups, Signal::ALL)), 'a group has no Signal constant');

        $properties = [];
        foreach ((new \ReflectionClass(Checks::class))->getProperties() as $property) {
            $type = $property->getType();
            if ($type instanceof \ReflectionNamedType && Check::class === $type->getName()) {
                $properties[] = $property->getName();
            }
        }
        self::assertSame(array_values(Checks::FIELDS), $properties);

        // Each property is the camel-cased group key.
        foreach (Checks::FIELDS as $group => $property) {
            self::assertSame(lcfirst(str_replace('_', '', ucwords($group, '_'))), $property, $group);
        }
    }

    /**
     * The API document's closed sets for a trigger and a check are the
     * constants this SDK names: every raw signal and group is a `Signal`, the
     * groups are exactly the `Checks` properties, and the results and
     * confidences are `CheckResult` and `Confidence`.
     */
    public function testTriggerAndCheckEnumsMatchTheConstants(): void
    {
        $schemas = self::json('openapi.json')['components']['schemas'] ?? null;
        self::assertIsArray($schemas);
        $trigger = $schemas['EventTriggerOut']['properties'] ?? null;
        $check = $schemas['CheckOut']['properties'] ?? null;
        self::assertIsArray($trigger);
        self::assertIsArray($check);

        $signals = $trigger['signal']['enum'] ?? null;
        $groups = $trigger['group']['enum'] ?? null;
        self::assertIsArray($signals);
        self::assertIsArray($groups);
        self::assertSame($groups, array_keys(Checks::FIELDS));
        self::assertEqualsCanonicalizing(Signal::ALL, array_values(array_unique([...$signals, ...$groups])));

        self::assertSame(CheckResult::ALL, $check['result']['enum'] ?? null);
        self::assertSame(Confidence::ALL, $check['confidence']['enum'] ?? null);
        self::assertSame(Confidence::ALL, $trigger['confidence']['enum'] ?? null);
    }

    public function testKeepsAnUnknownGroupAndReason(): void
    {
        $fixture = self::fixtureNamed('event_checks');
        $fixture['body']['checks']['a_group_added_later'] = ['result' => 'found', 'confidence' => 'low'];
        $fixture['body']['checks']['vpn'] = ['result' => 'not_checked', 'reason' => 'a_reason_added_later'];
        $fixture['body']['checks']['tor'] = ['result' => 'a_result_added_later'];
        $this->serve($fixture);

        $checks = $this->client()->events->get('req_1')->checks;
        self::assertNotNull($checks);

        $later = new Check(CheckResult::FOUND, confidence: Confidence::LOW);
        self::assertEquals(['a_group_added_later' => $later], $checks->others);
        self::assertEquals($later, $checks->get('a_group_added_later'));
        self::assertArrayHasKey('a_group_added_later', $checks->all());

        self::assertNotNull($checks->vpn);
        self::assertSame(CheckResult::NOT_CHECKED, $checks->vpn->result);
        self::assertSame('a_reason_added_later', $checks->vpn->reason);
        self::assertNotContains($checks->vpn->reason, CheckReason::ALL);
        self::assertNotNull($checks->tor);
        self::assertSame('a_result_added_later', $checks->tor->result);
    }

    public function testReadsAnEventWithoutTheNewFields(): void
    {
        $fixture = self::fixtureNamed('event_checks');
        unset($fixture['body']['checks'], $fixture['body']['visitor'], $fixture['body']['velocity']);
        $fixture['body']['triggers'] = [['signal' => 'vpn', 'weight' => 20, 'confidence' => 'high']];
        $this->serve($fixture);

        $event = $this->client()->events->get('req_1');
        self::assertNull($event->checks);
        self::assertNull($event->visitor);
        self::assertNull($event->velocity);
        self::assertNull($event->triggers[0]->group);
    }

    public function testReadsPartialVisitorAndVelocity(): void
    {
        $fixture = self::fixtureNamed('event_checks');
        unset(
            $fixture['body']['visitor']['last_seen_at'],
            $fixture['body']['velocity']['ip_events'],
            $fixture['body']['velocity']['distinct_networks'],
            $fixture['body']['velocity']['distinct_countries'],
        );
        $this->serve($fixture);

        $event = $this->client()->events->get('req_1');
        self::assertNotNull($event->visitor);
        self::assertNull($event->visitor->lastSeenAt);
        self::assertNotNull($event->velocity);
        self::assertNotNull($event->velocity->events);
        self::assertNull($event->velocity->ipEvents);
        self::assertNull($event->velocity->distinctNetworks);
        self::assertNull($event->velocity->distinctCountries);
    }

    public function testRefusesAMalformedCheck(): void
    {
        $fixture = self::fixtureNamed('event_checks');
        $fixture['body']['checks']['vpn'] = 'found';
        $this->serve($fixture);

        try {
            $this->client()->events->get('req_1');
            self::fail('a check that is not an object was read');
        } catch (ApiException $e) {
            self::assertSame('invalid_response', $e->getErrorCode());
        }
    }

    private static function contractDir(): string
    {
        return dirname(__DIR__).'/contract';
    }

    /** @return array<string, mixed> */
    private static function json(string $name): array
    {
        $raw = file_get_contents(self::contractDir().'/'.$name);
        self::assertIsString($raw);

        return json_decode($raw, true, 64, \JSON_THROW_ON_ERROR);
    }

    /** @return list<array<string, mixed>> */
    private static function fixturesFor(string $schema): array
    {
        $matching = [];
        foreach (self::json('fixtures.json')['responses'] as $fixture) {
            if ($fixture['schema'] === $schema) {
                $matching[] = $fixture;
            }
        }

        return $matching;
    }

    /** @return array<string, mixed> */
    private static function fixtureNamed(string $name): array
    {
        foreach (self::json('fixtures.json')['responses'] as $fixture) {
            if ($fixture['name'] === $name) {
                return $fixture;
            }
        }

        self::fail('no fixture named '.$name);
    }

    /**
     * Answers with a fixture body exactly as the server recorded it.
     *
     * @param array<string, mixed> $fixture
     */
    private function serve(array $fixture): void
    {
        $this->server?->stop();
        $this->server = TestServer::always(
            $fixture['status'],
            json_encode($fixture['body'], \JSON_THROW_ON_ERROR),
        );
    }

    private function client(): Client
    {
        self::assertNotNull($this->server);

        return new Client(TestServer::SECRET_KEY, ['endpoint' => $this->server->baseUrl(), 'allow_insecure_loopback' => true]);
    }
}
