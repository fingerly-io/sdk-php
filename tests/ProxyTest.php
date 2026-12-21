<?php

declare(strict_types=1);

namespace Fingerly\Tests;

use Fingerly\Client;
use Fingerly\ConfigurationException;
use Fingerly\Proxy;
use Fingerly\Proxy\ProxyRequest;
use Fingerly\Proxy\ProxyResponse;
use PHPUnit\Framework\TestCase;

/**
 * The same-origin proxy core: what it refuses, what it forwards, and what it
 * relays back.
 *
 * @internal
 */
final class ProxyTest extends TestCase
{
    private const CLIENT_IP = '203.0.113.7';
    private const PATH = '/k7x2qm4a';
    private const IDENTIFIED = '{"request_id":"req_1","visitor_id":"vis_1"}';

    private const SIGNATURE = 'sig1=:dGVzdC1zaWduYXR1cmU=:';
    private const SIGNATURE_INPUT = 'sig1=("@authority" "signature-agent");created=1735689600;keyid="k1";alg="ed25519";tag="web-bot-auth"';
    private const SIGNATURE_AGENT = '"https://chatgpt.com"';

    private ?TestServer $server = null;

    protected function tearDown(): void
    {
        $this->server?->stop();
        $this->server = null;
    }

    public function testRequiresACredentialAndAClientIp(): void
    {
        $ip = fn (ProxyRequest $request): string => self::CLIENT_IP;

        foreach ([
            ['client_ip' => $ip],
            ['proxy_key' => TestServer::PROXY_KEY],
            ['proxy_key' => TestServer::PROXY_KEY, 'client_ip' => 'not callable'],
        ] as $options) {
            try {
                new Proxy($options);
                self::fail('these options should have been refused');
            } catch (ConfigurationException $e) {
                self::assertNotSame('', $e->getMessage());
            }
        }
    }

    public function testRefusesOptionsItCouldNotHonour(): void
    {
        $base = [
            'proxy_key' => TestServer::PROXY_KEY,
            'client_ip' => fn (ProxyRequest $request): string => self::CLIENT_IP,
        ];

        foreach ([
            ['proxy_key' => TestServer::SECRET_KEY],
            ['path' => 'k7x2qm4a'],
            ['path' => '/'],
            ['path' => '///'],
            ['path' => ''],
            ['path' => '/a?b'],
            ['path' => '/a#b'],
            ['path' => self::PATH.'/'],
            ['path' => '//k7x2qm4a'],
            ['path' => '/a/../b'],
            ['path' => '/a/./b'],
            ['path' => '/a%2Fb'],
            ['path' => ' /k7x2qm4a'],
            ['path' => false],
            ['api_version' => 'beta'],
            ['max_body_bytes' => 0],
            ['max_body_bytes' => \PHP_INT_MAX],
            ['api_version' => 2],
            ['timeout' => 0],
            ['upstream' => 'https://user:pass@example.com'],
            ['on_error' => 'not callable'],
            ['prefix' => '/k7x2qm4a'],
        ] as $override) {
            try {
                new Proxy(array_merge($base, $override));
                self::fail(sprintf('%s should have been refused', json_encode(array_keys($override))));
            } catch (ConfigurationException $e) {
                self::assertNotSame('', $e->getMessage());
            }
        }
    }

    public function testForwardsToTheIngestUrlAndSendsOnlyVettedMetadata(): void
    {
        $this->server = TestServer::always(200, self::IDENTIFIED);
        $response = $this->proxy()->handle($this->identify(self::PATH));

        self::assertSame(200, $response->status);
        self::assertSame(self::IDENTIFIED, $response->body);

        $forwarded = $this->server()->first();
        self::assertSame('POST', $forwarded['method']);
        self::assertSame('/api/v1/ingest', $forwarded['path']);
        self::assertSame('{"signals":{}}', $forwarded['body']);
        self::assertSame(TestServer::PUBLIC_KEY, TestServer::header($forwarded, 'x-api-key'));
        self::assertSame(TestServer::PROXY_KEY, TestServer::header($forwarded, 'x-fingerly-proxy-key'));
        self::assertSame(self::CLIENT_IP, TestServer::header($forwarded, 'x-fingerly-client-ip'));
        self::assertSame('https://shop.example.com', TestServer::header($forwarded, 'x-fingerly-origin'));
        self::assertSame('Mozilla/5.0', TestServer::header($forwarded, 'x-fingerly-user-agent'));
        self::assertStringStartsWith('fingerly-php/', TestServer::header($forwarded, 'user-agent'));
        self::assertSame('php/'.Client::VERSION, TestServer::header($forwarded, 'x-fingerly-proxy-version'));
        self::assertMatchesRegularExpression(
            '~\A[a-z0-9][a-z0-9-]{0,31}/[0-9A-Za-z.+-]{1,32}\z~',
            TestServer::header($forwarded, 'x-fingerly-proxy-version'),
        );

        // The customer's own credentials are never passed on.
        self::assertSame('', TestServer::header($forwarded, 'cookie'));
        self::assertSame('', TestServer::header($forwarded, 'authorization'));
    }

    public function testPreservesRawBodyBytesVerbatimWithoutReencoding(): void
    {
        $rawEnvelope = '{"v":3,"signals":{"price":142.50,"order":[2,1],"space":1 }}';
        $this->server = TestServer::always(200, self::IDENTIFIED);
        $response = $this->proxy()->handle(new ProxyRequest(
            method: 'POST',
            path: self::PATH,
            headers: [
                'x-api-key' => TestServer::PUBLIC_KEY,
                'origin' => 'https://shop.example.com',
                'content-type' => 'application/json',
            ],
            body: $rawEnvelope,
        ));

        self::assertSame(200, $response->status);
        self::assertSame('/api/v1/ingest', $this->server()->first()['path']);
        self::assertSame($rawEnvelope, $this->server()->first()['body']);
    }

    /** api_version only chooses the upstream URL; the local path is the same. */
    public function testForwardsToTheConfiguredVersionsIngestUrl(): void
    {
        $this->server = TestServer::always(200, self::IDENTIFIED);
        $proxy = new Proxy([
            'proxy_key' => TestServer::PROXY_KEY,
            'path' => self::PATH,
            'api_version' => 'v2',
            'upstream' => $this->server()->baseUrl(), 'allow_insecure_loopback' => true,
            'client_ip' => fn (ProxyRequest $request): string => self::CLIENT_IP,
        ]);

        self::assertSame(200, $proxy->handle($this->identify(self::PATH))->status);
        self::assertSame('/api/v2/ingest', $this->server()->first()['path']);
    }

    public function testPassesOnAnIdempotencyKeyWhenTheSdkSentOne(): void
    {
        $this->server = TestServer::always(200, self::IDENTIFIED);
        $this->proxy()->handle($this->identify(self::PATH, ['idempotency-key' => 'abc-123']));

        self::assertSame('abc-123', TestServer::header($this->server()->first(), 'idempotency-key'));
    }

    /**
     * The path is the proxy's byte for byte. Anything a server, a CDN or a
     * PSR-7 library might read as the same path is still not it, so nothing
     * can reach the proxy by a spelling its configuration did not name.
     */
    public function testMatchesThePathByteForByte(): void
    {
        $this->server = TestServer::always(200, self::IDENTIFIED);
        $proxy = $this->proxy();

        foreach ([
            self::PATH.'/',
            self::PATH.'//',
            '/'.self::PATH,
            self::PATH.'/.',
            '/.'.self::PATH,
            '/x/..'.self::PATH,
            self::PATH.'%2F',
            '/%6B7x2qm4a',
            strtoupper(self::PATH),
            self::PATH.' ',
        ] as $path) {
            self::assertFalse($proxy->handles($this->identify($path)), $path.' was claimed');
        }
        self::assertSame(200, $proxy->handle($this->identify(self::PATH))->status);
        self::assertSame(1, $this->server()->requestCount());
    }

    /** Without a path the framework's route has already chosen the request. */
    public function testWithoutAPathAnswersWhateverTheFrameworkRoutedToIt(): void
    {
        $this->server = TestServer::always(200, self::IDENTIFIED);
        $proxy = new Proxy([
            'proxy_key' => TestServer::PROXY_KEY,
            'upstream' => $this->server()->baseUrl(), 'allow_insecure_loopback' => true,
            'client_ip' => fn (ProxyRequest $request): string => self::CLIENT_IP,
        ]);

        self::assertNull($proxy->path());
        self::assertTrue($proxy->handles($this->identify('/anything')));
        self::assertSame(200, $proxy->handle($this->identify('/anything'))->status);
        self::assertSame('/api/v1/ingest', $this->server()->first()['path']);
    }

    public function testRefusesEveryMethodButPost(): void
    {
        $this->server = TestServer::always(200, self::IDENTIFIED);
        $response = $this->proxy()->handle(new ProxyRequest(
            method: 'GET',
            path: self::PATH,
            headers: ['x-api-key' => TestServer::PUBLIC_KEY],
        ));

        self::assertSame(405, $response->status);
        self::assertSame('POST', $response->headers['allow']);

        // The path is checked first, so another path is not found at all.
        $elsewhere = $this->proxy()->handle(new ProxyRequest(method: 'GET', path: '/other'));
        self::assertSame(404, $elsewhere->status);
        self::assertSame(0, $this->server()->requestCount());
    }

    /** The path is matched exactly: nothing under it and nothing beside it. */
    /**
     * A HEAD answer carrying a body desynchronises a kept-alive connection on
     * servers that write whatever they are handed, so a HEAD refusal is empty.
     */
    public function testAHeadRefusalHasNoBody(): void
    {
        $this->server = TestServer::always(200, self::IDENTIFIED);
        $proxy = $this->proxy();

        foreach ([self::PATH, '/not-the-proxy'] as $path) {
            $response = $proxy->handle(new ProxyRequest('HEAD', $path, ['x-api-key' => TestServer::PUBLIC_KEY], ''));
            self::assertSame(self::PATH === $path ? 405 : 404, $response->status);
            self::assertSame('', $response->body);
        }
    }

    public function testRefusesEveryPathButItsOwn(): void
    {
        $this->server = TestServer::always(200, self::IDENTIFIED);
        $proxy = $this->proxy();

        foreach ([
            self::PATH.'/admin',
            self::PATH.'/supplement',
            self::PATH.'/events/req_1/supplement',
            self::PATH.'/api/v1/identify',
            self::PATH.'x',
            '/other',
            '/api/v1/events',
            '/',
            '',
        ] as $path) {
            $request = $this->identify($path);
            self::assertFalse($proxy->handles($request), $path.' was claimed');
            $refusal = $proxy->handle($request);
            self::assertSame(404, $refusal->status, $path.' was proxied');
            self::assertSame('no-store', $refusal->headers['cache-control'] ?? null);
        }
        self::assertSame(0, $this->server()->requestCount());
    }

    /**
     * With a proxy key the browser must present a public key for the same
     * deployment; the proxy forwards it alongside its own.
     */
    public function testRequiresAMatchingPublicKeyFromTheBrowser(): void
    {
        $this->server = TestServer::always(200, self::IDENTIFIED);
        $proxy = $this->proxy();

        foreach ([
            '',
            TestServer::SECRET_KEY,
            TestServer::PROXY_KEY,
            'fly_pk_staging_otherenvironment',
            'not-a-key',
        ] as $presented) {
            $request = $this->identify(self::PATH, ['x-api-key' => $presented]);
            self::assertSame(401, $proxy->handle($request)->status, $presented.' was accepted');
        }
        self::assertSame(0, $this->server()->requestCount());
    }

    /** A secret key is no proxy credential: the option is unknown and a proxy key is required. */
    public function testRefusesTheSecretKeyOptionAndRequiresAProxyKey(): void
    {
        $ip = fn (ProxyRequest $request): string => self::CLIENT_IP;

        foreach ([
            'secret_key alone' => ['secret_key' => TestServer::SECRET_KEY, 'client_ip' => $ip],
            'secret_key beside proxy_key' => ['proxy_key' => TestServer::PROXY_KEY, 'secret_key' => TestServer::SECRET_KEY, 'client_ip' => $ip],
        ] as $case => $options) {
            try {
                new Proxy($options);
                self::fail($case.' was accepted');
            } catch (ConfigurationException $e) {
                self::assertStringContainsString('Unknown option: secret_key', $e->getMessage(), $case);
                self::assertStringNotContainsString(TestServer::SECRET_KEY, $e->getMessage(), $case);
            }
        }

        foreach ([
            'no proxy_key' => [[], 'A Fingerly proxy key is required'],
            'secret key as proxy_key' => [['proxy_key' => TestServer::SECRET_KEY], 'A valid Fingerly proxy key is required'],
            'public key as proxy_key' => [['proxy_key' => TestServer::PUBLIC_KEY], 'A valid Fingerly proxy key is required'],
            'unknown environment' => [['proxy_key' => 'fly_px_testing_abc'], 'A valid Fingerly proxy key is required'],
            'empty proxy_key' => [['proxy_key' => ''], 'A valid Fingerly proxy key is required'],
            'non-string proxy_key' => [['proxy_key' => false], 'A valid Fingerly proxy key is required'],
        ] as $case => [$options, $message]) {
            try {
                new Proxy($options + ['client_ip' => $ip]);
                self::fail($case.' was accepted');
            } catch (ConfigurationException $e) {
                self::assertSame($message, $e->getMessage(), $case);
            }
        }
    }

    /**
     * No request carries a secret key upstream: a browser presenting one is
     * refused locally, and an accepted request forwards the public key and
     * the proxy key, never a `fly_sk_` key.
     */
    public function testNoSecretKeyEverTravelsUpstream(): void
    {
        $this->server = TestServer::always(200, self::IDENTIFIED);
        $proxy = $this->proxy();

        foreach (['fly_sk_production_browserheld', TestServer::SECRET_KEY, 'fly_sk_staging_browserheld'] as $presented) {
            $refused = $proxy->handle($this->identify(self::PATH, ['x-api-key' => $presented]));
            self::assertSame(401, $refused->status, $presented.' was accepted');
            self::assertSame('text/plain; charset=utf-8', $refused->headers['content-type'] ?? null);
            self::assertSame('no-store', $refused->headers['cache-control'] ?? null);
            self::assertStringNotContainsString($presented, $refused->body.json_encode($refused->headers));
        }
        self::assertSame(0, $this->server()->requestCount());

        $response = $proxy->handle($this->identify(self::PATH));

        self::assertSame(200, $response->status);
        self::assertSame(1, $this->server()->requestCount());
        $sent = $this->server()->first();
        self::assertSame(TestServer::PUBLIC_KEY, TestServer::header($sent, 'x-api-key'));
        self::assertSame(TestServer::PROXY_KEY, TestServer::header($sent, 'x-fingerly-proxy-key'));
        self::assertStringNotContainsString('fly_sk_', json_encode($sent['headers'], \JSON_THROW_ON_ERROR).$sent['body']);
    }

    public function testRefusesABodyThatDeclaresItselfTooLarge(): void
    {
        $this->server = TestServer::always(200, self::IDENTIFIED);
        $response = $this->proxy()->handle(
            $this->identify(self::PATH, ['content-length' => '2000000']),
        );

        self::assertSame(413, $response->status);
        self::assertSame(0, $this->server()->requestCount());
    }

    /** The declared size is only a hint; the real one is enforced while reading. */
    public function testRefusesABodyThatTurnsOutTooLarge(): void
    {
        $this->server = TestServer::always(200, self::IDENTIFIED);
        $proxy = new Proxy([
            'proxy_key' => TestServer::PROXY_KEY,
            'path' => self::PATH,
            'upstream' => $this->server()->baseUrl(), 'allow_insecure_loopback' => true,
            'max_body_bytes' => 16,
            'client_ip' => fn (ProxyRequest $request): string => self::CLIENT_IP,
        ]);

        // Both shapes a framework can hand over: a buffered string, and a
        // stream the core stops reading at its own limit.
        $stream = fopen('php://temp', 'r+b');
        self::assertIsResource($stream);
        fwrite($stream, str_repeat('x', 64));
        rewind($stream);

        foreach ([str_repeat('x', 64), $stream] as $body) {
            $response = $proxy->handle(new ProxyRequest(
                method: 'POST',
                path: self::PATH,
                headers: [
                    'x-api-key' => TestServer::PUBLIC_KEY,
                    'origin' => 'https://shop.example.com',
                ],
                body: $body,
            ));
            self::assertSame(413, $response->status);
        }
        self::assertSame(0, $this->server()->requestCount());
    }

    /**
     * Only the allowlisted headers are relayed. A content blocker can match a
     * response header by name, so nothing relayed may name Fingerly, and the
     * upstream framing headers would misdescribe the bytes we hand back.
     */
    public function testRelaysOnlyTheAllowlistedHeaders(): void
    {
        $this->server = TestServer::always(429, '{}', [
            'x-request-id' => 'req_trace',
            'ratelimit-limit' => '100',
            'ratelimit-remaining' => '0',
            'retry-after' => '7',
            'fingerly-balance-micros' => '100',
            'x-fingerly-request-id' => 'req_trace',
            'set-cookie' => 'a=b',
        ]);

        $response = $this->proxy()->handle($this->identify(self::PATH));

        self::assertSame([
            'cache-control' => 'no-store',
            'content-type' => 'application/json',
            'x-request-id' => 'req_trace',
            'ratelimit-limit' => '100',
            'ratelimit-remaining' => '0',
            'retry-after' => '7',
        ], $response->headers);
        foreach ($response->headers as $name => $value) {
            self::assertStringNotContainsStringIgnoringCase('fingerly', $name.': '.$value);
        }
    }

    public function testRelaysAnUpstreamRefusalUnchanged(): void
    {
        $this->server = TestServer::always(429, '{"error":{"code":"rate_limited","message":"slow","status":429}}');
        $response = $this->proxy()->handle($this->identify(self::PATH));

        self::assertSame(429, $response->status);
        self::assertStringContainsString('rate_limited', $response->body);
    }

    /**
     * An HTTP stack that receives a status outside 200 to 599 throws building
     * the response, so relaying one would surface a framework error page
     * from the proxy that must never throw.
     */
    public function testAnswers502WhenTheUpstreamStatusIsOutOfRange(): void
    {
        $this->server = TestServer::always(600, self::IDENTIFIED);
        $lines = [];
        $proxy = $this->failingProxy($this->server()->baseUrl(), $lines);

        $this->assertGatewayFailure($proxy->handle($this->identify(self::PATH)), 502, 'Bad gateway');
        self::assertCount(1, $lines);
        self::assertStringContainsString('600', $lines[0]);
    }

    /**
     * A value with a line break must never reach cURL, which writes it to the
     * wire as given: a visitor could otherwise add headers of their choosing,
     * x-fingerly-client-ip among them, to the upstream request.
     */
    public function testNeverCopiesALineBreakIntoAnUpstreamHeader(): void
    {
        $this->server = TestServer::always(200, self::IDENTIFIED);
        $response = $this->proxy()->handle($this->identify(self::PATH, [
            'x-fingerly-sdk-platform' => 'ios',
            'user-agent' => "Mozilla\r\nx-evil-ua: 1",
            'origin' => "https://a.example\r\nx-evil-origin: 1",
            'idempotency-key' => "abc\nx-evil-idem: 1",
            'content-type' => "application/json\r\nx-evil-type: 1",
        ]));

        self::assertSame(200, $response->status);
        $forwarded = $this->server()->first();
        self::assertSame('', TestServer::header($forwarded, 'x-evil-ua'));
        self::assertSame('', TestServer::header($forwarded, 'x-evil-origin'));
        self::assertSame('', TestServer::header($forwarded, 'x-evil-idem'));
        self::assertSame('', TestServer::header($forwarded, 'x-evil-type'));
        self::assertSame('', TestServer::header($forwarded, 'x-fingerly-user-agent'));
        self::assertArrayNotHasKey('x-fingerly-origin', $forwarded['headers']);
        self::assertSame('ios', TestServer::header($forwarded, 'x-fingerly-sdk-platform'));
        self::assertSame('', TestServer::header($forwarded, 'idempotency-key'));
        self::assertSame('application/json', TestServer::header($forwarded, 'content-type'));
    }

    public function testSendsNoBodyOnAStatusThatMayNotCarryOne(): void
    {
        $this->server = TestServer::always(204, '');
        $response = $this->proxy()->handle($this->identify(self::PATH));

        self::assertSame(204, $response->status);
        self::assertSame('', $response->body);
    }

    /**
     * The documented behaviour is to give Fingerly its deadline and then
     * answer, not to hold the browser's connection open.
     */
    public function testAnswers504WhenTheUpstreamStalls(): void
    {
        $this->server = TestServer::always(200, self::IDENTIFIED, [], 5.0);
        $lines = [];
        $proxy = $this->failingProxy($this->server()->baseUrl(), $lines);

        $started = microtime(true);
        $response = $proxy->handle($this->identify(self::PATH));

        self::assertLessThan(2.0, microtime(true) - $started);
        $this->assertGatewayFailure($response, 504, 'Gateway timeout');
        self::assertSame(['fingerly proxy: upstream timed out after 0.3s'], $lines);
    }

    /**
     * One deadline covers the whole exchange, body included, so an upstream
     * that keeps sending a byte at a time cannot stretch it.
     */
    public function testATricklingUpstreamCannotExtendTheDeadline(): void
    {
        $this->server = TestServer::start([[
            'status' => 200, 'body' => str_repeat(' ', 40).self::IDENTIFIED, 'trickle' => 0.05,
        ]]);
        $lines = [];
        $proxy = $this->failingProxy($this->server()->baseUrl(), $lines);

        $started = microtime(true);
        $response = $proxy->handle($this->identify(self::PATH));

        self::assertLessThan(1.5, microtime(true) - $started);
        $this->assertGatewayFailure($response, 504, 'Gateway timeout');
    }

    public function testAnswers502WhenTheUpstreamIsUnreachable(): void
    {
        $lines = [];
        // Port 1 is reserved and nothing listens on it.
        $proxy = $this->failingProxy('http://127.0.0.1:1', $lines);

        $this->assertGatewayFailure($proxy->handle($this->identify(self::PATH)), 502, 'Bad gateway');
        self::assertCount(1, $lines);
        self::assertStringStartsWith('fingerly proxy: upstream request failed: ', $lines[0]);
        self::assertStringNotContainsString("\n", $lines[0]);
    }

    /** A success the browser cannot read is not relayed as one. */
    public function testAnswers502WhenASuccessIsNotJson(): void
    {
        $this->server = TestServer::always(200, '{"request_id": "req_1", oops');
        $lines = [];
        $proxy = $this->failingProxy($this->server()->baseUrl(), $lines);

        $this->assertGatewayFailure($proxy->handle($this->identify(self::PATH)), 502, 'Bad gateway');
        self::assertSame(['fingerly proxy: upstream answered 200 with a body that is not JSON'], $lines);
    }

    /** Logging is the integration's business; a hook that throws changes nothing. */
    public function testAThrowingErrorHookDoesNotChangeTheAnswer(): void
    {
        $proxy = new Proxy([
            'proxy_key' => TestServer::PROXY_KEY,
            'path' => self::PATH,
            'upstream' => 'http://127.0.0.1:1', 'allow_insecure_loopback' => true,
            'client_ip' => fn (ProxyRequest $request): string => self::CLIENT_IP,
            'on_error' => static function (string $line): void {
                throw new \RuntimeException('the logger is down');
            },
        ]);

        self::assertSame(502, $proxy->handle($this->identify(self::PATH))->status);
    }

    /**
     * A client_ip that cannot be a header value is a bug in the integration,
     * and it must not become a header injection.
     */
    public function testRefusesAClientIpThatIsNotAPlainAddress(): void
    {
        $this->server = TestServer::always(200, self::IDENTIFIED);
        $proxy = new Proxy([
            'proxy_key' => TestServer::PROXY_KEY,
            'path' => self::PATH,
            'upstream' => $this->server()->baseUrl(), 'allow_insecure_loopback' => true,
            'client_ip' => fn (ProxyRequest $request): string => "1.2.3.4\r\nx-injected: yes",
        ]);

        self::assertSame(500, $proxy->handle($this->identify(self::PATH))->status);
        self::assertSame(0, $this->server()->requestCount());
    }

    /**
     * Exactly one IP literal or nothing is forwarded: anything else would
     * record the wrong visitor, or the proxy host itself, against the event.
     */
    public function testRefusesEveryClientIpThatIsNotExactlyOneAddress(): void
    {
        $this->server = TestServer::always(200, self::IDENTIFIED);

        foreach ([
            null, '', 'null', 'unknown', '1.2.3.4, 5.6.7.8', ' 1.2.3.4', "1.2.3.4\n", '1.2.3.4:443',
            '999.1.1.1', 'fe80::1%en0', '[2001:db8::1]', 7, false,
        ] as $value) {
            $proxy = new Proxy([
                'proxy_key' => TestServer::PROXY_KEY,
                'path' => self::PATH,
                'upstream' => $this->server()->baseUrl(), 'allow_insecure_loopback' => true,
                'client_ip' => static fn (ProxyRequest $request): mixed => $value,
                'on_error' => static function (string $line): void {},
            ]);
            $response = $proxy->handle($this->identify(self::PATH));

            self::assertSame(500, $response->status, var_export($value, true).' was accepted');
            self::assertSame('The client IP callback returned no valid address', $response->body);
            self::assertSame('text/plain; charset=utf-8', $response->headers['content-type']);
        }
        self::assertSame(0, $this->server()->requestCount());
    }

    public function testAcceptsEitherAddressFamily(): void
    {
        foreach (['198.51.100.9', '2001:db8::1', '::ffff:198.51.100.9'] as $address) {
            $this->server = TestServer::always(200, self::IDENTIFIED);
            $proxy = new Proxy([
                'proxy_key' => TestServer::PROXY_KEY,
                'path' => self::PATH,
                'upstream' => $this->server()->baseUrl(), 'allow_insecure_loopback' => true,
                'client_ip' => static fn (ProxyRequest $request): string => $address,
            ]);

            self::assertSame(200, $proxy->handle($this->identify(self::PATH))->status, $address);
            self::assertSame($address, TestServer::header($this->server()->first(), 'x-fingerly-client-ip'));
            $this->server()->stop();
        }
        $this->server = null;
    }

    /** Every request fails the same way until the code is fixed, so it is said once. */
    public function testReportsABrokenClientIpCallbackOncePerProcess(): void
    {
        (new \ReflectionProperty(Proxy::class, 'reportedClientIp'))->setValue(null, false);
        $lines = [];
        $proxy = new Proxy([
            'proxy_key' => TestServer::PROXY_KEY,
            'path' => self::PATH,
            'upstream' => 'http://127.0.0.1:1', 'allow_insecure_loopback' => true,
            'client_ip' => static function (ProxyRequest $request): string {
                throw new \RuntimeException('no header');
            },
            'on_error' => static function (string $line) use (&$lines): void {
                $lines[] = $line;
            },
        ]);

        for ($i = 0; $i < 3; ++$i) {
            self::assertSame(500, $proxy->handle($this->identify(self::PATH))->status);
        }
        self::assertSame(['fingerly proxy: the client_ip callback returned no valid IP address; nothing was forwarded'], $lines);
    }

    /** With no trusted header, the callback can fall back on the TCP peer. */
    public function testGivesTheCallbackThePeerAddress(): void
    {
        $this->server = TestServer::always(200, self::IDENTIFIED);
        $proxy = new Proxy([
            'proxy_key' => TestServer::PROXY_KEY,
            'path' => self::PATH,
            'upstream' => $this->server()->baseUrl(), 'allow_insecure_loopback' => true,
            'client_ip' => static fn (ProxyRequest $r): string => $r->header('cf-connecting-ip') ?: (string) $r->remoteAddress,
        ]);

        $proxy->handle(new ProxyRequest('POST', self::PATH, [
            'x-api-key' => TestServer::PUBLIC_KEY,
            'origin' => 'https://shop.example.com',
        ], '{}', '192.0.2.44'));

        self::assertSame('192.0.2.44', TestServer::header($this->server()->first(), 'x-fingerly-client-ip'));
    }

    public function testRefusesOriginlessBrowserPostWithoutSynthesizingOrigin(): void
    {
        $this->server = TestServer::always(200, self::IDENTIFIED);
        $response = $this->proxy()->handle(new ProxyRequest(
            method: 'POST',
            path: self::PATH,
            headers: [
                'x-api-key' => TestServer::PUBLIC_KEY,
                'host' => 'shop.example.com',
                'referer' => 'https://shop.example.com/checkout',
            ],
            body: '{"v":3}',
        ));

        self::assertSame(400, $response->status);
        self::assertSame('no-store', $response->headers['cache-control'] ?? null);
        self::assertSame('application/json', $response->headers['content-type'] ?? null);
        $decoded = json_decode($response->body, true, 16, \JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);
        self::assertSame('missing_origin', $decoded['error']['code'] ?? null);
        self::assertSame(0, $this->server()->requestCount());
    }

    public function testDiscardsInvalidOrSmuggledSdkPlatformValuesWithoutOrigin(): void
    {
        $this->server = TestServer::always(200, self::IDENTIFIED);
        $proxy = $this->proxy();

        foreach (['web', 'browser', 'IOS', ' ios ', 'ios,android', 'electron', ''] as $invalid) {
            $response = $proxy->handle(new ProxyRequest(
                method: 'POST',
                path: self::PATH,
                headers: [
                    'x-api-key' => TestServer::PUBLIC_KEY,
                    'x-fingerly-sdk-platform' => $invalid,
                    'host' => 'shop.example.com',
                ],
                body: '{}',
            ));
            self::assertSame(400, $response->status, var_export($invalid, true));
        }

        // Duplicate headers differing in case are joined rather than overwritten.
        $smuggled = $proxy->handle(new ProxyRequest(
            method: 'POST',
            path: self::PATH,
            headers: [
                'x-api-key' => TestServer::PUBLIC_KEY,
                'X-Fingerly-SDK-Platform' => 'ios',
                'x-fingerly-sdk-platform' => 'android',
            ],
            body: '{}',
        ));
        self::assertSame(400, $smuggled->status);
        self::assertSame(0, $this->server()->requestCount());
    }

    public function testForwardsValidNativePlatformsWithoutOriginOrSynthesizedOrigin(): void
    {
        $platforms = [
            'ios',
            'android',
            'react-native',
            'react-native-ios',
            'react-native-android',
            'flutter',
            'flutter-ios',
            'flutter-android',
            'lynx-ios',
            'lynx-android',
            'capacitor',
            'kotlin-multiplatform',
        ];

        foreach ($platforms as $platform) {
            $this->server = TestServer::always(200, self::IDENTIFIED);
            $response = $this->proxy()->handle(new ProxyRequest(
                method: 'POST',
                path: self::PATH,
                headers: [
                    'x-api-key' => TestServer::PUBLIC_KEY,
                    'X-FiNgErLy-SdK-pLaTfOrM' => $platform,
                    'host' => 'shop.example.com',
                ],
                body: '{"v":3}',
            ));

            self::assertSame(200, $response->status, $platform);
            $forwarded = $this->server()->first();
            self::assertSame($platform, TestServer::header($forwarded, 'x-fingerly-sdk-platform'));
            self::assertArrayNotHasKey('x-fingerly-origin', $forwarded['headers']);
            self::assertSame('shop.example.com', TestServer::header($forwarded, 'x-fingerly-host'));
            $this->server()->stop();
        }
        $this->server = null;
    }

    public function testStripsAllCallerSpoofedFingerlyHeaders(): void
    {
        $this->server = TestServer::always(200, self::IDENTIFIED);
        $response = $this->proxy()->handle($this->identify(self::PATH, [
            'host' => 'shop.example.com',
            'x-fingerly-proxy-key' => 'fly_px_production_attacker',
            'x-fingerly-key' => 'fly_px_production_attacker',
            'x-fingerly-client-ip' => '198.51.100.250',
            'x-fingerly-forwarded-for' => '198.51.100.250',
            'x-fingerly-origin' => 'https://evil.example',
            'x-fingerly-host' => 'evil.example',
            'x-fingerly-edge-tls-version' => 'TLSv1.3',
            'x-fingerly-sdk-platform' => 'web',
            'x-fingerly-custom' => 'spoof',
        ]));

        self::assertSame(200, $response->status);
        $forwarded = $this->server()->first();
        self::assertSame(TestServer::PROXY_KEY, TestServer::header($forwarded, 'x-fingerly-proxy-key'));
        self::assertSame(self::CLIENT_IP, TestServer::header($forwarded, 'x-fingerly-client-ip'));
        self::assertSame('https://shop.example.com', TestServer::header($forwarded, 'x-fingerly-origin'));
        self::assertSame('shop.example.com', TestServer::header($forwarded, 'x-fingerly-host'));
        self::assertArrayNotHasKey('x-fingerly-key', $forwarded['headers']);
        self::assertArrayNotHasKey('x-fingerly-forwarded-for', $forwarded['headers']);
        self::assertArrayNotHasKey('x-fingerly-edge-tls-version', $forwarded['headers']);
        self::assertArrayNotHasKey('x-fingerly-sdk-platform', $forwarded['headers']);
        self::assertArrayNotHasKey('x-fingerly-custom', $forwarded['headers']);
    }

    public function testForwardsFetchMetadataAndClientHintsAndRelays409RetryAfter(): void
    {
        $this->server = TestServer::always(409, '{"error":{"code":"request_in_progress"}}', [
            'retry-after' => '1',
            'x-request-id' => 'req_409',
        ]);
        $response = $this->proxy()->handle($this->identify(self::PATH, [
            'idempotency-key' => 'idem-v3',
            'sec-fetch-site' => 'same-origin',
            'sec-fetch-mode' => 'cors',
            'sec-fetch-dest' => 'empty',
            'sec-ch-ua' => '"Chromium";v="130"',
            'sec-ch-ua-mobile' => '?0',
            'sec-ch-ua-platform' => '"macOS"',
        ]));

        self::assertSame(409, $response->status);
        self::assertSame('1', $response->headers['retry-after'] ?? null);
        self::assertSame('req_409', $response->headers['x-request-id'] ?? null);

        $forwarded = $this->server()->first();
        self::assertSame('idem-v3', TestServer::header($forwarded, 'idempotency-key'));
        self::assertSame('same-origin', TestServer::header($forwarded, 'sec-fetch-site'));
        self::assertSame('cors', TestServer::header($forwarded, 'sec-fetch-mode'));
        self::assertSame('empty', TestServer::header($forwarded, 'sec-fetch-dest'));
        self::assertSame('"Chromium";v="130"', TestServer::header($forwarded, 'sec-ch-ua'));
        self::assertSame('?0', TestServer::header($forwarded, 'sec-ch-ua-mobile'));
        self::assertSame('"macOS"', TestServer::header($forwarded, 'sec-ch-ua-platform'));
    }

    public function testForwardsWebBotAuthHeadersUnchanged(): void
    {
        $this->server = TestServer::always(200, self::IDENTIFIED, [
            'x-request-id' => 'req_1',
            'fingerly-balance-micros' => '100',
        ]);
        $response = $this->proxy()->handle($this->identify(self::PATH, self::signed(self::SIGNATURE, self::SIGNATURE_AGENT)));

        self::assertSame(200, $response->status);
        self::assertSame(self::IDENTIFIED, $response->body);
        self::assertSame('req_1', $response->headers['x-request-id'] ?? null);
        self::assertSame('no-store', $response->headers['cache-control'] ?? null);
        self::assertArrayNotHasKey('fingerly-balance-micros', $response->headers);

        $forwarded = $this->server()->first();
        self::assertSame(self::SIGNATURE, TestServer::header($forwarded, 'signature'));
        self::assertSame(self::SIGNATURE_INPUT, TestServer::header($forwarded, 'signature-input'));
        self::assertSame(self::SIGNATURE_AGENT, TestServer::header($forwarded, 'signature-agent'));
        self::assertSame('shop.example.com', TestServer::header($forwarded, 'x-fingerly-host'));
        self::assertArrayNotHasKey('x-custom-token', $forwarded['headers']);
    }

    public function testDropsAWebBotAuthHeaderOver4096Bytes(): void
    {
        $this->server = TestServer::always(200, self::IDENTIFIED);
        $atCap = '"https://'.str_repeat('a', 4096 - 10).'"';
        self::assertSame(4096, \strlen($atCap));
        $response = $this->proxy()->handle($this->identify(self::PATH, self::signed('sig1=:'.str_repeat('A', 4097).':', $atCap)));

        self::assertSame(200, $response->status);
        $forwarded = $this->server()->first();
        self::assertArrayNotHasKey('signature', $forwarded['headers']);
        self::assertSame(self::SIGNATURE_INPUT, TestServer::header($forwarded, 'signature-input'));
        self::assertSame($atCap, TestServer::header($forwarded, 'signature-agent'));
    }

    public function testHandlesConfiguredCrossOriginCorsPreflightAndPost(): void
    {
        $this->server = TestServer::always(200, self::IDENTIFIED);
        $proxy = new Proxy([
            'proxy_key' => TestServer::PROXY_KEY,
            'path' => self::PATH,
            'allowed_origins' => ['https://app.example.com'],
            'upstream' => $this->server()->baseUrl(), 'allow_insecure_loopback' => true,
            'client_ip' => fn (ProxyRequest $request): string => self::CLIENT_IP,
        ]);

        $pre = $proxy->handle(new ProxyRequest('OPTIONS', self::PATH, ['origin' => 'https://app.example.com']));
        self::assertSame(204, $pre->status);
        self::assertSame('', $pre->body);
        self::assertSame('https://app.example.com', $pre->headers['access-control-allow-origin'] ?? null);
        self::assertStringContainsString('x-fingerly-sdk-platform', $pre->headers['access-control-allow-headers'] ?? '');
        // The agent's browser adds the Web Bot Auth headers itself and never preflights them.
        self::assertStringNotContainsString('signature', $pre->headers['access-control-allow-headers'] ?? '');
        self::assertStringContainsString('retry-after', $pre->headers['access-control-expose-headers'] ?? '');

        foreach ([['origin' => 'https://evil.example.com'], []] as $headers) {
            $refused = $proxy->handle(new ProxyRequest('OPTIONS', self::PATH, $headers));
            self::assertSame(405, $refused->status);
            self::assertSame('POST, OPTIONS', $refused->headers['allow'] ?? null);
            self::assertArrayNotHasKey('access-control-allow-origin', $refused->headers);
        }

        $post = $proxy->handle($this->identify(self::PATH, ['origin' => 'https://app.example.com']));
        self::assertSame(200, $post->status);
        self::assertSame('https://app.example.com', $post->headers['access-control-allow-origin'] ?? null);
    }

    public function testAllowedOriginsAreSpelledAsABrowserSendsThem(): void
    {
        $base = ['proxy_key' => TestServer::PROXY_KEY, 'path' => self::PATH, 'client_ip' => fn (ProxyRequest $request): string => self::CLIENT_IP];
        // A trailing slash or capitals would otherwise never equal an Origin.
        $proxy = new Proxy($base + ['allowed_origins' => ['https://App.Example.com/', 'http://localhost:5173']]);
        foreach (['https://app.example.com', 'http://localhost:5173'] as $origin) {
            $pre = $proxy->handle(new ProxyRequest('OPTIONS', self::PATH, ['origin' => $origin]));
            self::assertSame(204, $pre->status, $origin);
        }
        foreach (['https://app.example.com/checkout', 'app.example.com', 'https://user@app.example.com', '*'] as $entry) {
            try {
                new Proxy($base + ['allowed_origins' => [$entry]]);
                self::fail($entry.' should have been refused');
            } catch (ConfigurationException $e) {
                self::assertStringContainsString('allowed_origins', $e->getMessage());
            }
        }
    }

    /** The callback sees the request, so it can read whatever header you trust. */
    public function testReadsTheAddressFromTheRequestTheIntegrationChose(): void
    {
        $this->server = TestServer::always(200, self::IDENTIFIED);
        $proxy = new Proxy([
            'proxy_key' => TestServer::PROXY_KEY,
            'path' => self::PATH,
            'upstream' => $this->server()->baseUrl(), 'allow_insecure_loopback' => true,
            'client_ip' => fn (ProxyRequest $request): string => $request->header('cf-connecting-ip'),
        ]);

        $proxy->handle($this->identify(self::PATH, ['cf-connecting-ip' => '198.51.100.9']));

        self::assertSame('198.51.100.9', TestServer::header($this->server()->first(), 'x-fingerly-client-ip'));
    }

    /** A framework with no adapter builds the request itself. */
    public function testBuildsARequestFromSuperglobals(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = self::PATH.'?ignored=1';
        $_SERVER['HTTP_X_API_KEY'] = TestServer::PUBLIC_KEY;
        $_SERVER['CONTENT_TYPE'] = 'application/json';
        $_SERVER['REMOTE_ADDR'] = '192.0.2.44';

        $request = ProxyRequest::fromGlobals();
        self::assertSame('192.0.2.44', $request->remoteAddress);

        self::assertSame('POST', $request->method);
        self::assertSame(self::PATH, $request->path);

        // A path that parse_url() would read as a host name stays a path.
        $_SERVER['REQUEST_URI'] = '/'.self::PATH;
        self::assertSame('/'.self::PATH, ProxyRequest::fromGlobals()->path);
        self::assertSame(TestServer::PUBLIC_KEY, $request->header('x-api-key'));
        self::assertSame('application/json', $request->header('content-type'));
    }

    public function testAResponseCanBeWrittenDirectly(): void
    {
        $response = new ProxyResponse(204, ['cache-control' => 'no-store'], '');

        ob_start();
        $response->send();
        self::assertSame('', (string) ob_get_clean());
    }

    /** @return array<string, string> */
    private static function signed(string $signature, string $agent): array
    {
        return [
            'host' => 'shop.example.com',
            'x-custom-token' => 'app-header',
            'signature' => $signature,
            'signature-input' => self::SIGNATURE_INPUT,
            'signature-agent' => $agent,
        ];
    }

    /**
     * A proxy with a short deadline that records what it reports.
     *
     * @param list<string> $lines
     */
    private function failingProxy(string $upstream, array &$lines): Proxy
    {
        return new Proxy([
            'proxy_key' => TestServer::PROXY_KEY,
            'path' => self::PATH,
            'upstream' => $upstream,
            'allow_insecure_loopback' => true,
            'timeout' => 0.3,
            'client_ip' => fn (ProxyRequest $request): string => self::CLIENT_IP,
            'on_error' => static function (string $line) use (&$lines): void {
                $lines[] = $line;
            },
        ]);
    }

    /** A short plain-text answer that is never cached and names nobody. */
    private function assertGatewayFailure(ProxyResponse $response, int $status, string $body): void
    {
        self::assertSame($status, $response->status);
        self::assertSame($body, $response->body);
        self::assertSame('no-store', $response->headers['cache-control'] ?? null);
        self::assertSame('text/plain; charset=utf-8', $response->headers['content-type'] ?? null);
        foreach ($response->headers as $name => $value) {
            self::assertStringNotContainsStringIgnoringCase('fingerly', $name.': '.$value);
        }
        self::assertStringNotContainsStringIgnoringCase('fingerly', $response->body);
    }

    private function proxy(): Proxy
    {
        self::assertNotNull($this->server);

        return new Proxy([
            'proxy_key' => TestServer::PROXY_KEY,
            'path' => self::PATH,
            'upstream' => $this->server()->baseUrl(), 'allow_insecure_loopback' => true,
            'client_ip' => fn (ProxyRequest $request): string => self::CLIENT_IP,
        ]);
    }

    /**
     * Builds an identification request as the browser SDK sends one.
     *
     * @param array<string, string> $overrides
     */
    private function identify(string $path, array $overrides = []): ProxyRequest
    {
        return new ProxyRequest(
            method: 'POST',
            path: $path,
            headers: array_merge([
                'x-api-key' => TestServer::PUBLIC_KEY,
                'content-type' => 'application/json',
                'origin' => 'https://shop.example.com',
                'user-agent' => 'Mozilla/5.0',
                'cookie' => 'session=secret',
                'authorization' => 'Bearer customer-token',
            ], $overrides),
            body: '{"signals":{}}',
        );
    }

    private function server(): TestServer
    {
        self::assertNotNull($this->server);

        return $this->server;
    }
}
