<?php

declare(strict_types=1);

namespace Fingerly\Tests;

/** Response bodies the happy-path tests read back. */
final class Fixtures
{
    /**
     * A complete event object: the contract's `event_web`, with the request
     * id, visitor and score the tests ask for.
     *
     * @return array<string, mixed>
     */
    public static function eventObject(string $requestId = 'req_1', ?int $score = 12): array
    {
        $event = self::contractBody('event_web');
        $event['request_id'] = $requestId;
        $event['visitor']['id'] = 'vis_1';
        $event['risk'] = null === $score ? null : ['score' => $score, 'level' => 'low', 'threshold' => 40];
        if (null === $score) {
            $event['signals'] = null;
        }

        return $event;
    }

    /** An event read: the event object and the keys beside it. */
    public static function event(string $requestId = 'req_1', ?int $score = 12): string
    {
        return json_encode(self::eventRead(self::eventObject($requestId, $score)), \JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, mixed> $event
     *
     * @return array<string, mixed>
     */
    public static function eventRead(array $event): array
    {
        return ['event' => $event, 'has_document' => false, 'consumed_at' => null, 'document' => null];
    }

    /** No such event: never issued, or past retention. */
    public static function notFound(): string
    {
        return json_encode([
            'error' => ['code' => 'event_not_found', 'message' => 'No such event', 'status' => 404],
            'request_id' => 'req_trace',
        ], \JSON_THROW_ON_ERROR);
    }

    /** The event was accepted and is still being recorded. */
    public static function pending(): string
    {
        return json_encode([
            'error' => ['code' => 'event_pending', 'message' => 'Event is still being recorded', 'status' => 404],
            'request_id' => 'req_trace',
        ], \JSON_THROW_ON_ERROR);
    }

    public static function page(int $page = 1, int $pageSize = 50, int $rows = 1): string
    {
        $decoded = [];
        for ($index = 0; $index < $rows; ++$index) {
            $decoded[] = self::eventObject('req_'.$index);
        }

        return json_encode(
            ['rows' => $decoded, 'page' => $page, 'page_size' => $pageSize],
            \JSON_THROW_ON_ERROR,
        );
    }

    /**
     * One response body of the vendored contract fixtures, by name.
     *
     * @return array<string, mixed>
     */
    public static function contractBody(string $name): array
    {
        foreach (self::contract()['responses'] as $fixture) {
            if ($fixture['name'] === $name) {
                return $fixture['body'];
            }
        }

        throw new \LogicException('no contract fixture named '.$name);
    }

    /**
     * The vendored `fixtures.json`.
     *
     * @return array{schema: int, groups: list<string>, responses: list<array{name: string, schema: string, status: int, body: array<string, mixed>}>, webhooks: list<array<string, mixed>>}
     */
    public static function contract(): array
    {
        static $contract = null;
        if (null === $contract) {
            $raw = file_get_contents(\dirname(__DIR__).'/contract/fixtures.json');
            if (false === $raw) {
                throw new \LogicException('contract/fixtures.json is missing');
            }
            $contract = json_decode($raw, true, 64, \JSON_THROW_ON_ERROR);
        }

        return $contract;
    }
}
