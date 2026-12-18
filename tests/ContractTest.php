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
use Fingerly\Client;
use Fingerly\EventTrigger;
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
