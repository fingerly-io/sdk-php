<?php

declare(strict_types=1);

namespace Fingerly;

/** Who an event's visitor is: `EventObject::$visitor`. */
final class EventVisitor
{
    /**
     * @param null|string             $id           who this visitor is, stable across their visits. Null when
     *                                              `identifiable` is false
     * @param string                  $kind         `human`, `ai_bot`, `automation` or `search_crawler`; see
     *                                              {@see VisitorKind}
     * @param bool                    $identifiable false when the report carried too little to identify anyone
     * @param bool                    $isNew        whether this is the first time this visitor was seen; false
     *                                              when `identifiable` is false
     * @param int                     $confidence   how sure the identification is, 0 to 100; 0 when
     *                                              `identifiable` is false
     * @param null|\DateTimeImmutable $firstSeenAt  when this visitor was first seen. Null when `identifiable` is
     *                                              false or the time was not recorded
     * @param null|\DateTimeImmutable $lastSeenAt   when this visitor was seen before this event. Null on a first
     *                                              visit, when `identifiable` is false, or when the time was not
     *                                              recorded
     * @param null|EventAi            $ai           the AI agent when `kind` is {@see VisitorKind::AI_BOT}; null
     *                                              otherwise
     */
    public function __construct(
        public readonly ?string $id,
        public readonly string $kind,
        public readonly bool $identifiable,
        public readonly bool $isNew,
        public readonly int $confidence,
        public readonly ?\DateTimeImmutable $firstSeenAt,
        public readonly ?\DateTimeImmutable $lastSeenAt,
        public readonly ?EventAi $ai,
    ) {}

    /**
     * @param array<string, mixed> $member
     *
     * @throws ApiException if the member is not a visitor this SDK can read
     *
     * @internal
     */
    public static function fromMember(array $member, string $at): self
    {
        return new self(
            id: Json::requiredNullableString($member, 'id', $at),
            kind: Json::requiredString($member, 'kind', $at),
            identifiable: Json::requiredBool($member, 'identifiable', $at),
            isNew: Json::requiredBool($member, 'is_new', $at),
            confidence: Json::requiredInt($member, 'confidence', $at),
            firstSeenAt: Json::requiredNullableTime($member, 'first_seen_at', $at),
            lastSeenAt: Json::requiredNullableTime($member, 'last_seen_at', $at),
            ai: EventAi::fromMember(Json::requiredNullableObject($member, 'ai', $at), Json::path($at, 'ai')),
        );
    }
}
