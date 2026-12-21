<?php

declare(strict_types=1);

namespace Fingerly\Tests;

use Fingerly\AiAgentId;
use Fingerly\AiProvider;
use Fingerly\AiPurpose;
use Fingerly\ApiException;
use Fingerly\Client;
use Fingerly\ConfigurationException;
use Fingerly\SuspectLevel;
use Fingerly\VisitorKind;
use PHPUnit\Framework\TestCase;

/**
 * Event reads and the list filters.
 *
 * @internal
 */
final class EventsTest extends TestCase
{
    private ?TestServer $server = null;

    protected function tearDown(): void
    {
        $this->server?->stop();
        $this->server = null;
    }

    public function testReadsOneEvent(): void
    {
        $this->server = TestServer::always(200, Fixtures::event());
        $read = $this->client()->events->get('req_1');
        $event = $read->event;

        self::assertSame('req_1', $event->requestId);
        self::assertSame('vis_1', $event->visitor->id);
        self::assertTrue($event->visitor->identifiable);
        self::assertNotNull($event->risk);
        self::assertSame(12, $event->risk->score);
        self::assertTrue($event->isScored());
        self::assertSame(SuspectLevel::LOW, $event->risk->level);
        self::assertSame('2026-09-16T09:41:12.482+00:00', $event->occurredAt->format('Y-m-d\TH:i:s.vP'));
        self::assertFalse($read->hasDocument);
        self::assertNull($read->consumedAt);
        self::assertNull($read->document);
    }

    /**
     * A request id is part of a URL path, so it is escaped rather than trusted
     * to contain no separator of its own.
     */
    public function testEscapesTheRequestIdInThePath(): void
    {
        $this->server = TestServer::always(200, Fixtures::event('req/../secret'));
        $this->client()->events->get('req/../secret?x=1');

        $request = $this->server()->first();
        self::assertSame('/api/v1/events/req%2F..%2Fsecret%3Fx%3D1', $request['path']);
        self::assertSame('', $request['query']);
    }

    /**
     * Escaping leaves dots alone and cURL resolves dot segments, so `..` would
     * address a route above /events with the secret key, and `` or `.` the
     * event list. They are refused before anything is sent.
     */
    public function testRefusesARequestIdThatIsADotSegment(): void
    {
        $this->server = TestServer::always(200, Fixtures::event());
        $client = $this->client();

        foreach (['', '.', '..'] as $requestId) {
            try {
                $client->events->get($requestId);
                self::fail(sprintf('request id "%s" should have been refused', $requestId));
            } catch (ConfigurationException $e) {
                self::assertNotSame('', $e->getMessage());
            }
        }
        self::assertSame(0, $this->server()->requestCount(), 'a dot-segment request id was sent');
    }

    /** Only a whole dot segment is refused: a dot inside an id is ordinary. */
    public function testReadsARequestIdThatContainsADot(): void
    {
        $this->server = TestServer::always(200, Fixtures::event('a.b'));
        $event = $this->client()->events->get('a.b')->event;

        self::assertSame('a.b', $event->requestId);
        self::assertSame('/api/v1/events/a.b', $this->server()->first()['path']);
    }

    /** A null risk means unscored and must never be read as zero. */
    public function testAnUnscoredEventIsNotAZero(): void
    {
        $this->server = TestServer::always(200, Fixtures::event('req_1', null));
        $event = $this->client()->events->get('req_1')->event;

        self::assertNull($event->risk);
        self::assertFalse($event->isScored());
        self::assertNull($event->signals);
    }

    /** The event read carries when the event was consumed and the archived document. */
    public function testReadsTheKeysBesideTheEvent(): void
    {
        $body = Fixtures::eventRead(Fixtures::eventObject());
        $body['has_document'] = true;
        $body['consumed_at'] = '2026-09-17T12:01:00.000Z';
        $body['document'] = ['schema' => 1, 'request_id' => 'req_1'];
        $this->server = TestServer::always(200, json_encode($body, \JSON_THROW_ON_ERROR));

        $read = $this->client()->events->get('req_1');
        self::assertTrue($read->hasDocument);
        self::assertNotNull($read->consumedAt);
        self::assertSame('2026-09-17T12:01:00.000+00:00', $read->consumedAt->format('Y-m-d\TH:i:s.vP'));
        self::assertSame(['schema' => 1, 'request_id' => 'req_1'], $read->document);
    }

    /** A key the API adds after this build shipped is still reachable, beside the event and inside it. */
    public function testKeepsTheResponseBodyAsItArrived(): void
    {
        $body = Fixtures::eventRead(Fixtures::eventObject());
        $body['invented_later'] = 'still here';
        $body['event']['invented_later'] = 'inside too';
        $this->server = TestServer::always(200, json_encode($body, \JSON_THROW_ON_ERROR));

        $read = $this->client()->events->get('req_1');
        self::assertSame('still here', $read->raw['invented_later']);
        self::assertSame('inside too', $read->event->raw['invented_later']);
    }

    /**
     * Every key of the event object is always sent, so a missing one is a
     * response this SDK cannot read, named by its full path.
     */
    public function testRefusesAnEventWithAMissingKey(): void
    {
        foreach (['event.tag', 'event.visitor.is_new', 'event.risk.threshold', 'event.signals.vpn', 'event.velocity.hours_1.ip_events', 'has_document'] as $path) {
            $body = Fixtures::eventRead(Fixtures::eventObject());
            $keys = explode('.', $path);
            $last = array_pop($keys);
            $member = &$body;
            foreach ($keys as $key) {
                $member = &$member[$key];
            }
            unset($member[$last], $member);
            $this->server?->stop();
            $this->server = TestServer::always(200, json_encode($body, \JSON_THROW_ON_ERROR));

            try {
                $this->client()->events->get('req_1');
                self::fail($path.' was not required');
            } catch (ApiException $e) {
                self::assertSame('invalid_response', $e->getErrorCode(), $path);
                self::assertSame(['field' => $path], $e->getDetails(), $path);
            }
        }
    }

    public function testSendsNoQueryWhenNothingIsFiltered(): void
    {
        $this->server = TestServer::always(200, Fixtures::page(1, 50, 0));
        $page = $this->client()->events->list();

        self::assertSame('/api/v1/events', $this->server()->first()['path']);
        self::assertSame('', $this->server()->first()['query']);
        self::assertSame(1, $page->page);
        self::assertSame(50, $page->pageSize);
        self::assertSame([], $page->rows);
    }

    public function testSendsOnlyTheFiltersThatWereSet(): void
    {
        $this->server = TestServer::always(200, Fixtures::page(2, 25, 1));
        $page = $this->client()->events->list([
            'from' => new \DateTimeImmutable('2026-09-17T00:00:00+00:00'),
            'to' => '2026-09-18T00:00:00Z',
            'page' => 2,
            'limit' => 25,
            'visitor' => 'vis_1',
            'level' => 'high',
            'kind' => VisitorKind::AI_BOT,
            'ai_agent' => AiAgentId::CHATGPT_AGENT,
            'ai_provider' => AiProvider::OPENAI,
            'ai_purpose' => AiPurpose::USER_FETCH,
        ]);

        $query = $this->server()->first()['query'];
        foreach ([
            'kind=ai_bot',
            'ai_agent=chatgpt-agent',
            'ai_provider=openai',
            'ai_purpose=user_fetch',
            'from=2026-09-17T00%3A00%3A00%2B00%3A00',
            'to=2026-09-18T00%3A00%3A00Z',
            'page=2',
            'limit=25',
            'visitor=vis_1',
            'level=high',
        ] as $expected) {
            self::assertStringContainsString($expected, $query);
        }
        self::assertCount(1, $page->rows);
        self::assertSame('req_0', $page->rows[0]->requestId);
    }

    public function testRefusesAPageOrLimitOfZero(): void
    {
        $this->server = TestServer::always(200, Fixtures::page());
        $client = $this->client();

        foreach ([['page' => 0], ['limit' => 0], ['page' => -1]] as $query) {
            try {
                $client->events->list($query);
                self::fail('an invalid filter should have been refused');
            } catch (ConfigurationException $e) {
                self::assertNotSame('', $e->getMessage());
            }
        }
        self::assertSame(0, $this->server()->requestCount(), 'an invalid filter was sent');
    }

    public function testRefusesAFilterItDoesNotKnow(): void
    {
        $this->server = TestServer::always(200, Fixtures::page());

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessageMatches('/levl/');
        $this->client()->events->list(['levl' => 'high']);
    }

    public function testRefusesAFilterThatIsNotAString(): void
    {
        $this->server = TestServer::always(200, Fixtures::page());

        foreach ([['visitor' => ['a']], ['level' => 1.5], ['kind' => true], ['ai_agent' => 7], ['ai_provider' => 7], ['ai_purpose' => ['training']]] as $query) {
            try {
                $this->client()->events->list($query);
                self::fail('must be refused: '.json_encode($query));
            } catch (ConfigurationException $e) {
                self::assertStringContainsString((string) array_key_first($query), $e->getMessage());
            }
        }
        self::assertSame(0, $this->server()->requestCount(), 'an invalid filter was sent');
    }

    public function testRefusesAWindowBoundThatIsNotADate(): void
    {
        $this->server = TestServer::always(200, Fixtures::page());

        $this->expectException(ConfigurationException::class);
        $this->client()->events->list(['from' => 12345]);
    }

    /**
     * A missing event (never issued, or past retention) is reported at once,
     * in one request: there is nothing to wait for.
     */
    public function testReportsAMissingEventWithoutRetrying(): void
    {
        $this->server = TestServer::always(404, Fixtures::notFound());

        try {
            $this->client()->events->get('req_1');
            self::fail('a missing event should have raised');
        } catch (ApiException $e) {
            self::assertSame(404, $e->getStatus());
            self::assertTrue($e->isEventNotFound());
            self::assertFalse($e->isPending());
            self::assertSame('req_trace', $e->getRequestId());
        }
        self::assertSame(1, $this->server()->requestCount());
    }

    /**
     * An accepted request id whose event is still being recorded is a 404 of
     * its own: an API error carrying Retry-After, distinct from a missing
     * event, and never retried by the SDK.
     */
    public function testReportsAPendingEventWithRetryAfterWithoutRetrying(): void
    {
        $this->server = TestServer::always(404, Fixtures::pending(), ['retry-after' => '2']);

        try {
            $this->client()->events->get('req_1');
            self::fail('a pending event should have raised');
        } catch (ApiException $e) {
            self::assertSame(404, $e->getStatus());
            self::assertSame('event_pending', $e->getErrorCode());
            self::assertTrue($e->isPending());
            self::assertFalse($e->isEventNotFound());
            self::assertSame(2, $e->getRetryAfter());
            self::assertSame('req_trace', $e->getRequestId());
        }
        self::assertSame(1, $this->server()->requestCount());
    }

    /** Only a 404 with the pending code is pending. */
    public function testPendingIsNarrow(): void
    {
        $this->server = TestServer::always(429, '{"error":{"code":"event_pending","status":429}}');

        try {
            $this->client()->events->get('req_1');
            self::fail('the read should have raised');
        } catch (ApiException $e) {
            self::assertFalse($e->isPending());
        }
    }

    /** A plain 404 without the structured code is not the missing-event one. */
    public function testDoesNotReadAnUnstructured404AsAMissingEvent(): void
    {
        $this->server = TestServer::always(404, 'not json at all');

        try {
            $this->client()->events->get('req_1');
            self::fail('the read should have raised');
        } catch (ApiException $e) {
            self::assertSame(404, $e->getStatus());
            self::assertFalse($e->isEventNotFound());
        }
    }

    /** Every other failure propagates as it arrived, once. */
    public function testPropagatesAnyOtherFailure(): void
    {
        $this->server = TestServer::always(403, json_encode([
            'error' => ['code' => 'forbidden', 'message' => 'no', 'status' => 403],
        ], \JSON_THROW_ON_ERROR));

        try {
            $this->client()->events->get('req_1');
            self::fail('the read should have raised');
        } catch (ApiException $e) {
            self::assertSame(403, $e->getStatus());
        }
        self::assertSame(1, $this->server()->requestCount());
    }

    private function client(): Client
    {
        self::assertNotNull($this->server);

        return new Client(TestServer::SECRET_KEY, ['endpoint' => $this->server()->baseUrl(), 'allow_insecure_loopback' => true]);
    }

    private function server(): TestServer
    {
        self::assertNotNull($this->server);

        return $this->server;
    }
}
