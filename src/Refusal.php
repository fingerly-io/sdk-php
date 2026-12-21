<?php

declare(strict_types=1);

namespace Fingerly;

/** Which request was refused, and why: the `data` of an `identification.refused` webhook. */
final class Refusal
{
    /**
     * @param string               $requestId         identifies the refused request
     * @param string               $sdkKeyId          the SDK key the request was sent with
     * @param null|string          $projectId         the key's project. Null when the request named no key that exists
     * @param string               $reason            why the request was refused; see {@see RefusalReason}
     * @param int                  $status            the HTTP status the request was answered with
     * @param null|int             $retryAfterSeconds when a rate refusal can be retried. Null for any other reason
     * @param null|string          $scope             which limit refused the request; see {@see RateLimitScope}.
     *                                                Null when none applies
     * @param int                  $suppressed        how many refusals of the same reason were folded into this one
     *                                                since the last one sent
     * @param array<string, mixed> $raw               the payload exactly as it arrived
     */
    public function __construct(
        public readonly string $requestId,
        public readonly string $sdkKeyId,
        public readonly ?string $projectId,
        public readonly string $reason,
        public readonly int $status,
        public readonly ?int $retryAfterSeconds,
        public readonly ?string $scope,
        public readonly int $suppressed,
        public readonly array $raw = [],
    ) {}

    /**
     * @param array<string, mixed> $body
     *
     * @throws ApiException if the body is not a refusal this SDK can read
     *
     * @internal
     */
    public static function fromArray(array $body, string $at = ''): self
    {
        return new self(
            requestId: Json::requiredString($body, 'request_id', $at),
            sdkKeyId: Json::requiredString($body, 'sdk_key_id', $at),
            projectId: Json::requiredNullableString($body, 'project_id', $at),
            reason: Json::requiredString($body, 'reason', $at),
            status: Json::requiredInt($body, 'status', $at),
            retryAfterSeconds: Json::requiredNullableInt($body, 'retry_after_seconds', $at),
            scope: Json::requiredNullableString($body, 'scope', $at),
            suppressed: Json::requiredInt($body, 'suppressed', $at),
            raw: $body,
        );
    }
}
