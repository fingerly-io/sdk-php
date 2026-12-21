<?php

declare(strict_types=1);

namespace Fingerly;

/** One page of events: what {@see Events::list()} answers. */
final class EventList
{
    /**
     * @param list<EventObject>    $rows     the events on this page, newest first; empty past the last page
     * @param int                  $page     the page number, from 1
     * @param int                  $pageSize how many rows a full page holds
     * @param array<string, mixed> $raw      the response body exactly as it arrived
     */
    public function __construct(
        public readonly array $rows,
        public readonly int $page,
        public readonly int $pageSize,
        public readonly array $raw = [],
    ) {}

    /**
     * @param array<string, mixed> $body
     *
     * @throws ApiException if the body is not a page this SDK can read
     *
     * @internal
     */
    public static function fromArray(array $body): self
    {
        $rows = [];
        foreach (Json::requiredList($body, 'rows') as $index => $row) {
            $at = Json::path('rows', $index);
            if (!is_array($row) || ([] !== $row && array_is_list($row))) {
                throw new ApiException(200, 'invalid_response', ['field' => $at]);
            }

            /** @var array<string, mixed> $row */
            $rows[] = EventObject::fromArray($row, $at);
        }

        return new self(
            rows: $rows,
            page: Json::requiredInt($body, 'page'),
            pageSize: Json::requiredInt($body, 'page_size'),
            raw: $body,
        );
    }
}
