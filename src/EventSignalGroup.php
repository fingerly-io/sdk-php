<?php

declare(strict_types=1);

namespace Fingerly;

/**
 * One signal group's answer on an event: a property of {@see EventSignals}.
 *
 * ```php
 * if (CheckResult::FOUND === $event->signals?->vpn?->result) {
 *     // A VPN counted on this event.
 * }
 * ```
 */
final class EventSignalGroup
{
    /**
     * @param string                 $result     `found`, `not_found` or `not_checked`; see {@see CheckResult}
     * @param null|string            $confidence with `found`, the highest confidence in `fired`: `low`, `medium` or
     *                                           `high` ({@see Confidence}); null otherwise
     * @param bool                   $partial    true only with `not_found`, when some of the group's signals ran and
     *                                           others could not
     * @param null|string            $reason     with `not_checked`, why: see {@see CheckReason}; null otherwise
     * @param list<EventFiredSignal> $fired      the signals that count in this group, each with its weight; empty
     *                                           unless `result` is `found`
     */
    public function __construct(
        public readonly string $result,
        public readonly ?string $confidence = null,
        public readonly bool $partial = false,
        public readonly ?string $reason = null,
        public readonly array $fired = [],
    ) {}

    /**
     * @throws ApiException if the member is not a group entry this SDK can read
     *
     * @internal
     */
    public static function fromMember(mixed $member, string $at): self
    {
        if (!is_array($member) || ([] !== $member && array_is_list($member))) {
            throw new ApiException(200, 'invalid_response', ['field' => $at]);
        }

        /** @var array<string, mixed> $member */
        $fired = [];
        foreach (Json::requiredList($member, 'fired', $at) as $index => $entry) {
            $fired[] = EventFiredSignal::fromMember($entry, Json::path(Json::path($at, 'fired'), $index));
        }

        return new self(
            result: Json::requiredString($member, 'result', $at),
            confidence: Json::requiredNullableString($member, 'confidence', $at),
            partial: Json::requiredBool($member, 'partial', $at),
            reason: Json::requiredNullableString($member, 'reason', $at),
            fired: $fired,
        );
    }
}
