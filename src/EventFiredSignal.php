<?php

declare(strict_types=1);

namespace Fingerly;

/** One signal that counts in a group: an entry of `EventSignalGroup::$fired`. */
final class EventFiredSignal
{
    /**
     * @param string      $signal     the signal, such as `vpn_public`; see {@see Signal}
     * @param int         $weight     what this signal added to the score, as weighted when the event was scored
     * @param null|string $confidence `low`, `medium` or `high`; see {@see Confidence}. Null when the signal carries none
     */
    public function __construct(
        public readonly string $signal,
        public readonly int $weight,
        public readonly ?string $confidence,
    ) {}

    /**
     * @throws ApiException if the member is not a signal this SDK can read
     *
     * @internal
     */
    public static function fromMember(mixed $member, string $at): self
    {
        if (!is_array($member) || array_is_list($member)) {
            throw new ApiException(200, 'invalid_response', ['field' => $at]);
        }

        /** @var array<string, mixed> $member */
        return new self(
            signal: Json::requiredString($member, 'signal', $at),
            weight: Json::requiredInt($member, 'weight', $at),
            confidence: Json::requiredNullableString($member, 'confidence', $at),
        );
    }
}
