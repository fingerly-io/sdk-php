<?php

declare(strict_types=1);

namespace Fingerly\Tests;

use Fingerly\AgentSightingsAnswer;
use Fingerly\AiAgentId;
use Fingerly\AiProvider;
use Fingerly\AiPurpose;
use Fingerly\AiRuntime;
use Fingerly\AiVerificationMethod;
use Fingerly\AiVerificationResult;
use Fingerly\Anonymity;
use Fingerly\ApiException;
use Fingerly\CheckReason;
use Fingerly\CheckResult;
use Fingerly\Client;
use Fingerly\Confidence;
use Fingerly\DeviceKind;
use Fingerly\Environment;
use Fingerly\EventFiredSignal;
use Fingerly\EventObject;
use Fingerly\EventSignalGroup;
use Fingerly\EventSignals;
use Fingerly\EventState;
use Fingerly\EventVelocityWindow;
use Fingerly\OperatingSystem;
use Fingerly\Platform;
use Fingerly\Refusal;
use Fingerly\RefusalReason;
use Fingerly\SdkPlatform;
use Fingerly\Signal;
use Fingerly\StateReason;
use Fingerly\SuspectLevel;
use Fingerly\VisitorKind;
use Fingerly\Webhook;
use Fingerly\WebhookEventType;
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
    /**
     * Answers only the browser and native SDKs read: `/identify` for a
     * publishable key, and `/ingest`. A server SDK never receives them.
     */
    private const CLIENT_ONLY = ['IdentifyOut', 'IdentifyLegacyFlat'];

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
        self::assertSame(2, self::json('fixtures.json')['schema'], 'the fixtures are not the grouped event shape');
    }

    /**
     * Every response fixture is read through the SDK path that receives it,
     * and each event object is written back from its typed properties and
     * compared with the fixture, so a key this SDK drops or misreads fails
     * here.
     */
    public function testReadsEveryResponseFixture(): void
    {
        $responses = self::json('fixtures.json')['responses'];
        self::assertNotEmpty($responses);
        $read = 0;

        foreach ($responses as $fixture) {
            $name = $fixture['name'];
            $body = $fixture['body'];

            switch ($fixture['schema']) {
                case 'EventReadOut':
                    $this->serve($fixture);
                    $result = $this->client()->events->get('req_1');
                    self::assertEventIs($body['event'], $result->event, $name);
                    self::assertSame($body['has_document'], $result->hasDocument, $name);
                    self::assertSame($body['consumed_at'], self::time($result->consumedAt), $name);
                    self::assertSame($body['document'], $result->document, $name);
                    self::assertSame($body, $result->raw, $name);

                    break;

                case 'EventListOut':
                    $this->serve($fixture);
                    $page = $this->client()->events->list();
                    self::assertSame($body['page'], $page->page, $name);
                    self::assertSame($body['page_size'], $page->pageSize, $name);
                    self::assertCount(count($body['rows']), $page->rows, $name);
                    foreach ($page->rows as $index => $row) {
                        self::assertEventIs($body['rows'][$index], $row, $name.' row '.$index);
                    }

                    break;

                case 'EventObject':
                    self::assertEventIs($body, EventObject::fromArray($body), $name);

                    break;

                case 'IdentifyBackendOut':
                    // A backend calling /identify directly gets the event
                    // object; a replay of an answer with no verdict gets null.
                    if (null === $body['event']) {
                        self::assertTrue($body['duplicate'], $name);
                    } else {
                        self::assertEventIs($body['event'], EventObject::fromArray($body['event'], 'event'), $name);
                    }

                    break;

                case 'WebhookEnvelope':
                    $delivery = Webhook::parse(json_encode($body, \JSON_THROW_ON_ERROR));
                    self::assertSame($body['type'], $delivery->type, $name);
                    self::assertSame($body['id'], $delivery->id, $name);
                    if (WebhookEventType::IDENTIFICATION_REFUSED === $body['type']) {
                        self::assertInstanceOf(Refusal::class, $delivery->data, $name);
                        self::assertSame($body['data'], $delivery->data->raw, $name);
                        self::assertSame($body['data']['request_id'], $delivery->data->requestId, $name);
                    } else {
                        self::assertInstanceOf(EventObject::class, $delivery->data, $name);
                        self::assertEventIs($body['data'], $delivery->data, $name);
                    }

                    break;

                case 'AgentSightingsOut':
                    $answer = AgentSightingsAnswer::fromArray($body);
                    self::assertSame($body['rules_version'], $answer->rulesVersion, $name);
                    self::assertCount(count($body['items']), $answer->items, $name);

                    break;

                case 'ErrorResponse':
                    $this->serve($fixture);

                    try {
                        $this->client()->events->get('req_1');
                        self::fail($name.' should have failed');
                    } catch (ApiException $e) {
                        self::assertSame($fixture['status'], $e->getStatus(), $name);
                        self::assertSame($body['error']['code'] ?? null, $e->getErrorCode(), $name);
                        self::assertSame($body['request_id'] ?? null, $e->getRequestId(), $name);
                    }

                    break;

                default:
                    self::assertContains($fixture['schema'], self::CLIENT_ONLY, $name.' has a schema this test does not read');
                    self::assertStringStartsWith('identify_', $name);
            }
            ++$read;
        }

        self::assertSame(count($responses), $read);
    }

    /**
     * A newer server can add a key, a signal group and an enum value; this
     * build reads all three and loses none of them.
     */
    public function testReadsTheForwardCompatFixture(): void
    {
        $body = self::fixtureNamed('forward_compat')['body'];
        $event = EventObject::fromArray($body);

        self::assertSame(['added' => 'later'], $event->raw['future_key']);
        self::assertSame('future_kind', $event->visitor->kind);
        self::assertNotContains($event->visitor->kind, VisitorKind::ALL);
        self::assertSame(Anonymity::NONE, $event->network?->anonymity);

        $signals = $event->signals;
        self::assertNotNull($signals);
        self::assertSame(['future_group'], array_keys($signals->others));
        self::assertEquals(
            new EventSignalGroup(CheckResult::FOUND, Confidence::HIGH, false, null, [new EventFiredSignal('future_signal', 0, Confidence::HIGH)]),
            $signals->get('future_group'),
        );
        self::assertArrayHasKey('future_group', $signals->all());
        self::assertSame(CheckResult::NOT_FOUND, $signals->tor?->result);
    }

    /** `risk` and `signals` are null on an unscored event, never a zero score. */
    public function testReadsAnUnscoredEvent(): void
    {
        $event = EventObject::fromArray(self::fixtureNamed('event_unscored')['body']);

        self::assertFalse($event->isScored());
        self::assertNull($event->risk);
        self::assertNull($event->signals);
    }

    public function testReadsAnUnidentifiableEvent(): void
    {
        $event = EventObject::fromArray(self::fixtureNamed('event_unidentifiable')['body']);

        self::assertFalse($event->visitor->identifiable);
        self::assertNull($event->visitor->id);
        self::assertSame(0, $event->visitor->confidence);
        self::assertNull($event->velocity?->minutes5->events);
        self::assertSame(VisitorKind::AI_BOT, $event->visitor->kind);

        $ai = $event->visitor->ai;
        self::assertNotNull($ai);
        self::assertSame(AiAgentId::CHATGPT_USER, $ai->id);
        self::assertSame(AiProvider::OPENAI, $ai->provider);
        self::assertSame(AiPurpose::USER_FETCH, $ai->purpose);
        self::assertSame(AiRuntime::PROVIDER_CLOUD, $ai->runtime);
        self::assertTrue($ai->declared);
        self::assertSame(AiVerificationMethod::IP_LIST, $ai->verification->method);
        self::assertSame(AiVerificationResult::PASS, $ai->verification->result);
    }

    /** A group the event did not record is null; a group that ran is an entry. */
    public function testReadsGroupsTheEventDidNotRecord(): void
    {
        $signals = EventObject::fromArray(self::fixtureNamed('event_outside_platform')['body'])->signals;
        self::assertNotNull($signals);

        $recorded = array_keys($signals->all());
        self::assertNotEmpty($recorded);
        self::assertLessThan(36, count($recorded));
        foreach (array_keys(EventSignals::FIELDS) as $group) {
            self::assertSame(in_array($group, $recorded, true), null !== $signals->get($group), $group);
        }
    }

    /** Events stored under the old instrumentation names answer with the new ones. */
    public function testReadsTheInstrumentationGroupUnderItsName(): void
    {
        $signals = EventObject::fromArray(self::fixtureNamed('event_stored_old_names')['body'])->signals;
        self::assertNotNull($signals);

        $group = $signals->instrumentationDetected;
        self::assertNotNull($group);
        self::assertSame($group, $signals->get(Signal::INSTRUMENTATION_DETECTED));
        self::assertSame(CheckResult::FOUND, $group->result);
        self::assertSame(Signal::INSTRUMENTATION, $group->fired[0]->signal);
        self::assertSame([], $signals->others);
    }

    public function testRefusesAMalformedGroup(): void
    {
        $fixture = self::fixtureNamed('event_read');
        $fixture['body']['event']['signals']['vpn'] = 'found';
        $this->serve($fixture);

        try {
            $this->client()->events->get('req_1');
            self::fail('a group that is not an object was read');
        } catch (ApiException $e) {
            self::assertSame('invalid_response', $e->getErrorCode());
            self::assertSame(['field' => 'event.signals.vpn'], $e->getDetails());
        }
    }

    /**
     * The missing-event failure is recognised from the fixture the server
     * records for it, not from a status alone.
     */
    public function testRecognisesTheNotFoundFixture(): void
    {
        $this->serve(self::fixtureNamed('not_found'));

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

    /**
     * One typed property per group the server scores, keyed by the same wire
     * keys, so a group the server adds fails here until this SDK names it.
     */
    public function testSignalFieldsAreExactlyTheServerGroups(): void
    {
        $groups = self::json('fixtures.json')['groups'];
        self::assertIsArray($groups);
        self::assertCount(36, $groups);

        self::assertSame($groups, array_keys(EventSignals::FIELDS), 'EventSignals::FIELDS is not in catalogue order');
        self::assertEqualsCanonicalizing($groups, self::schema('EventSignals')['required'] ?? null);
        self::assertSame([], array_values(array_diff($groups, Signal::ALL)), 'a group has no Signal constant');

        $properties = [];
        foreach ((new \ReflectionClass(EventSignals::class))->getProperties() as $property) {
            $type = $property->getType();
            if ($type instanceof \ReflectionNamedType && EventSignalGroup::class === $type->getName()) {
                $properties[] = $property->getName();
            }
        }
        self::assertSame(array_values(EventSignals::FIELDS), $properties);

        // Each property is the camel-cased group key.
        foreach (EventSignals::FIELDS as $group => $property) {
            self::assertSame(lcfirst(str_replace('_', '', ucwords($group, '_'))), $property, $group);
        }
    }

    /**
     * The API document's closed sets are the constants this SDK names, so a
     * value the server adds turns this red until its constant exists.
     */
    public function testEnumsMatchTheConstants(): void
    {
        $fired = self::schema('EventFiredSignal')['properties'];
        $group = self::schema('EventSignalGroup')['properties'];
        $event = self::schema('EventObject')['properties'];
        $visitor = self::schema('EventVisitor')['properties'];
        $device = self::schema('EventDevice')['properties'];
        $ai = self::schema('EventAI')['properties'];

        self::assertEqualsCanonicalizing(
            Signal::ALL,
            array_values(array_unique([...$fired['signal']['enum'], ...self::json('fixtures.json')['groups']])),
        );
        self::assertSame(Confidence::ALL, self::values($fired['confidence']));
        self::assertSame(CheckResult::ALL, self::values($group['result']));
        self::assertSame(Confidence::ALL, self::values($group['confidence']));
        self::assertSame(CheckReason::ALL, self::values($group['reason']));

        self::assertSame(StateReason::ALL, self::values($event['state_reason']));
        self::assertSame(Environment::ALL, self::values($event['environment']));
        self::assertSame(EventState::ALL, self::values($event['state']));
        self::assertSame(SuspectLevel::ALL, self::values(self::schema('EventRisk')['properties']['level']));
        self::assertSame(Anonymity::ALL, self::values(self::schema('EventNetwork')['properties']['anonymity']));
        self::assertSame(Platform::ALL, self::values($device['platform']));
        self::assertSame(DeviceKind::ALL, self::values($device['kind']));
        self::assertSame(OperatingSystem::ALL, self::values($device['os']));
        self::assertSame(SdkPlatform::ALL, self::values(self::schema('EventSDK')['properties']['platform']));
        self::assertSame([], array_values(array_diff(self::values($visitor['kind']), VisitorKind::ALL)));
        // Every refusal reason the API documents has a constant, and no
        // constant names a reason the API does not send.
        self::assertEqualsCanonicalizing(RefusalReason::ALL, self::values(self::schema('Refusal')['properties']['reason']));

        self::assertSame(AiAgentId::ALL, self::values($ai['id']));
        self::assertSame(AiProvider::ALL, self::values($ai['provider']));
        self::assertSame(AiPurpose::ALL, self::values($ai['purpose']));
        self::assertSame(AiRuntime::ALL, self::values($ai['runtime']));
        $verification = self::schema('EventAIVerification')['properties'];
        self::assertSame(AiVerificationMethod::ALL, self::values($verification['method']));
        self::assertSame(AiVerificationResult::ALL, self::values($verification['result']));

        $agent = self::schema('AIAgentOut')['properties'];
        self::assertSame(AiAgentId::ALL, self::values($agent['id']));
        self::assertSame(AiProvider::ALL, self::values($agent['provider']));

        $filters = [];
        foreach (self::json('openapi.json')['paths']['/api/v1/events']['get']['parameters'] ?? [] as $parameter) {
            $filters[$parameter['name']] = $parameter['schema']['enum'] ?? null;
        }
        self::assertSame($filters['ai_agent'] ?? null, AiAgentId::ALL);
        self::assertSame($filters['ai_provider'] ?? null, AiProvider::ALL);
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
        self::assertArrayNotHasKey('deferred_token', $schemas['IdentifyOut']['properties'] ?? []);
    }

    /**
     * Asserts that the typed event, written back to the wire from its
     * properties, is the fixture without the keys this build does not know,
     * and that those keys are still in `raw`.
     *
     * @param array<string, mixed> $body
     */
    private static function assertEventIs(array $body, EventObject $event, string $name): void
    {
        $known = array_intersect_key($body, array_flip([
            'request_id', 'project_id', 'occurred_at', 'environment', 'origin', 'tag', 'state', 'state_reason',
            'page', 'visitor', 'risk', 'signals', 'device', 'sdk', 'network', 'velocity',
        ]));
        self::assertSame(self::sorted($known), self::sorted(self::wire($event)), $name);
        self::assertSame($body, $event->raw, $name);
    }

    /**
     * An event object back in its wire shape, built only from typed
     * properties.
     *
     * @return array<string, mixed>
     */
    private static function wire(EventObject $event): array
    {
        $ai = $event->visitor->ai;
        $signals = null;
        if (null !== $event->signals) {
            $signals = array_fill_keys(array_keys(EventSignals::FIELDS), null);
            foreach ($event->signals->all() as $group => $entry) {
                $signals[$group] = [
                    'result' => $entry->result,
                    'confidence' => $entry->confidence,
                    'partial' => $entry->partial,
                    'reason' => $entry->reason,
                    'fired' => array_map(static fn (EventFiredSignal $fired): array => [
                        'signal' => $fired->signal,
                        'weight' => $fired->weight,
                        'confidence' => $fired->confidence,
                    ], $entry->fired),
                ];
            }
        }
        $window = static fn (EventVelocityWindow $window): array => [
            'events' => $window->events,
            'ip_events' => $window->ipEvents,
            'distinct_networks' => $window->distinctNetworks,
            'distinct_countries' => $window->distinctCountries,
        ];
        $network = $event->network;

        return [
            'request_id' => $event->requestId,
            'project_id' => $event->projectId,
            'occurred_at' => self::time($event->occurredAt),
            'environment' => $event->environment,
            'origin' => $event->origin,
            'tag' => $event->tag,
            'state' => $event->state,
            'state_reason' => $event->stateReason,
            'page' => null === $event->page ? null : ['host' => $event->page->host, 'path' => $event->page->path],
            'visitor' => [
                'id' => $event->visitor->id,
                'kind' => $event->visitor->kind,
                'identifiable' => $event->visitor->identifiable,
                'is_new' => $event->visitor->isNew,
                'confidence' => $event->visitor->confidence,
                'first_seen_at' => self::time($event->visitor->firstSeenAt),
                'last_seen_at' => self::time($event->visitor->lastSeenAt),
                'ai' => null === $ai ? null : [
                    'id' => $ai->id,
                    'name' => $ai->name,
                    'provider' => $ai->provider,
                    'provider_name' => $ai->providerName,
                    'purpose' => $ai->purpose,
                    'runtime' => $ai->runtime,
                    'declared' => $ai->declared,
                    'verification' => ['method' => $ai->verification->method, 'result' => $ai->verification->result],
                ],
            ],
            'risk' => null === $event->risk ? null : [
                'score' => $event->risk->score,
                'level' => $event->risk->level,
                'threshold' => $event->risk->threshold,
            ],
            'signals' => $signals,
            'device' => [
                'platform' => $event->device->platform,
                'kind' => $event->device->kind,
                'os' => $event->device->os,
                'agent' => null === $event->device->agent ? null : [
                    'name' => $event->device->agent->name,
                    'version' => $event->device->agent->version,
                ],
            ],
            'sdk' => ['platform' => $event->sdk->platform, 'version' => $event->sdk->version, 'key_id' => $event->sdk->keyId],
            'network' => null === $network ? null : [
                'ip_network' => $network->ipNetwork,
                'asn' => null === $network->asn ? null : ['number' => $network->asn->number, 'name' => $network->asn->name],
                'location' => null === $network->location ? null : [
                    'country_code' => $network->location->countryCode,
                    'country_name' => $network->location->countryName,
                ],
                'anonymity' => $network->anonymity,
            ],
            'velocity' => null === $event->velocity ? null : [
                'minutes_5' => $window($event->velocity->minutes5),
                'hours_1' => $window($event->velocity->hours1),
                'hours_24' => $window($event->velocity->hours24),
            ],
        ];
    }

    /** A time as the API writes it: UTC with milliseconds. */
    private static function time(?\DateTimeImmutable $time): ?string
    {
        return $time?->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }

    /**
     * An object's keys sorted at every depth, so two objects compare without
     * regard to key order; lists keep their order.
     */
    private static function sorted(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }
        $value = array_map(self::sorted(...), $value);
        if (!array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }

    /**
     * The values of an enum schema, without the null of a nullable one.
     *
     * @param array<string, mixed> $property
     *
     * @return list<mixed>
     */
    private static function values(array $property): array
    {
        self::assertIsArray($property['enum'] ?? null);

        return array_values(array_filter($property['enum'], static fn ($value): bool => null !== $value));
    }

    /** @return array<string, mixed> */
    private static function schema(string $name): array
    {
        $schema = self::json('openapi.json')['components']['schemas'][$name] ?? null;
        self::assertIsArray($schema, 'the API document has no schema '.$name);

        return $schema;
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
