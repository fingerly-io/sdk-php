<?php

declare(strict_types=1);

namespace Fingerly;

/**
 * What {@see Events::get()} answers: the event object, and what the archive
 * and the consume route add beside it.
 */
final class EventRead
{
    /**
     * @param EventObject               $event       the identification
     * @param bool                      $hasDocument whether the archived submission can be read now: false until it
     *                                               has been archived, in the seconds after identification
     * @param null|\DateTimeImmutable   $consumedAt  when the event was first consumed with {@see Events::consume()}.
     *                                               Null while it has not been
     * @param null|array<string, mixed> $document    what Fingerly keeps of the submission: the scoring record and
     *                                               the IP intelligence, with no raw signals, user agent or address.
     *                                               Deliberately opaque, not a public contract. Null while
     *                                               `hasDocument` is false, or when the archive could not answer
     *                                               in time
     * @param array<string, mixed>      $raw         the response body exactly as it arrived
     */
    public function __construct(
        public readonly EventObject $event,
        public readonly bool $hasDocument,
        public readonly ?\DateTimeImmutable $consumedAt,
        public readonly ?array $document,
        public readonly array $raw = [],
    ) {}

    /**
     * @param array<string, mixed> $body
     *
     * @throws ApiException if the body is not an event read this SDK can read
     *
     * @internal
     */
    public static function fromArray(array $body, bool $lenient = false): self
    {
        return new self(
            event: EventObject::fromArray(Json::requiredObject($body, 'event'), 'event', $lenient),
            hasDocument: Json::requiredBool($body, 'has_document'),
            consumedAt: Json::requiredNullableTime($body, 'consumed_at'),
            document: Json::requiredNullableObject($body, 'document'),
            raw: $body,
        );
    }
}
