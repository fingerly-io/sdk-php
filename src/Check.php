<?php

declare(strict_types=1);

namespace Fingerly;

/**
 * One signal group's answer on one event, an entry of {@see Checks}.
 *
 * Every field stays a string, so a result, reason or confidence the API adds
 * later still arrives; compare with {@see CheckResult}, {@see CheckReason} and
 * {@see Confidence}.
 */
final class Check
{
    /**
     * @param string      $result     `found`, `not_found` or `not_checked`; see {@see CheckResult}
     * @param null|string $reason     why the group was not checked, set only with `not_checked`; see {@see CheckReason}
     * @param null|string $confidence the strongest confidence among the group's triggers, set only with `found`;
     *                                see {@see Confidence}
     * @param bool        $partial    true on a `not_found` when some of the group's signals could not run, so the
     *                                answer covers only part of the group
     */
    public function __construct(
        public readonly string $result,
        public readonly ?string $reason = null,
        public readonly ?string $confidence = null,
        public readonly bool $partial = false,
    ) {}

    /**
     * @throws ApiException if the entry is not an object with a string result
     *
     * @internal
     */
    public static function fromMember(mixed $member, string $group): self
    {
        if (!is_array($member) || !is_string($member['result'] ?? null)) {
            throw new ApiException(200, 'invalid_response', ['field' => 'checks.'.$group]);
        }

        /** @var array<string, mixed> $member */
        return new self(
            result: Json::string($member, 'result'),
            reason: Json::nullableString($member, 'reason'),
            confidence: Json::nullableString($member, 'confidence'),
            partial: true === ($member['partial'] ?? false),
        );
    }
}
