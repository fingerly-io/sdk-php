<?php

declare(strict_types=1);

namespace Fingerly;

/**
 * One webhook delivery: the envelope every delivery shares, and its payload.
 *
 * `$data` is typed by `$type`: an {@see EventObject} for
 * {@see WebhookEventType::IDENTIFICATION_COMPLETED} and
 * {@see WebhookEventType::VISITOR_SUSPECT}, a {@see Refusal} for
 * {@see WebhookEventType::IDENTIFICATION_REFUSED}, and the decoded array for
 * any other type, so a new event type needs no SDK upgrade.
 *
 * ```php
 * $delivery = Webhook::parse($payload);
 * if ($delivery->data instanceof EventObject) {
 *     $score = $delivery->data->risk?->score;
 * }
 * ```
 */
final class WebhookEvent
{
    /**
     * @param string                                   $id             identifies this delivery; persist it to
     *                                                                 deduplicate, because a webhook may arrive
     *                                                                 more than once
     * @param string                                   $type           the event name, such as
     *                                                                 `identification.completed`; see
     *                                                                 {@see WebhookEventType}
     * @param int                                      $version        the envelope version
     * @param string                                   $organizationId the organisation the event belongs to
     * @param string                                   $environment    the deployment the event came from
     * @param \DateTimeImmutable                       $createdAt      when Fingerly recorded the event
     * @param array<string, mixed>|EventObject|Refusal $data           the payload, typed by `$type`
     * @param array<string, mixed>                     $raw            the delivery exactly as it was decoded
     */
    public function __construct(
        public readonly string $id,
        public readonly string $type,
        public readonly int $version,
        public readonly string $organizationId,
        public readonly string $environment,
        public readonly \DateTimeImmutable $createdAt,
        public readonly array|EventObject|Refusal $data,
        public readonly array $raw = [],
    ) {}

    /**
     * @param array<string, mixed> $body
     *
     * @throws ApiException if the body is not a delivery this SDK can read; {@see Webhook::parse()}
     *                      reports it as a WebhookException
     *
     * @internal
     */
    public static function fromArray(array $body): self
    {
        $id = Json::string($body, 'id');
        $type = Json::string($body, 'type');
        $createdAt = Json::timestamp($body, 'created_at');
        $data = match ($type) {
            WebhookEventType::IDENTIFICATION_COMPLETED, WebhookEventType::VISITOR_SUSPECT => EventObject::fromArray(Json::requiredObject($body, 'data'), 'data'),
            WebhookEventType::IDENTIFICATION_REFUSED => Refusal::fromArray(Json::requiredObject($body, 'data'), 'data'),
            default => Json::nullableArray($body, 'data') ?? [],
        };

        return new self(
            id: $id,
            type: $type,
            version: (int) ($body['version'] ?? 0),
            organizationId: Json::nullableString($body, 'organization_id') ?? '',
            environment: Json::nullableString($body, 'environment') ?? '',
            createdAt: $createdAt,
            data: $data,
            raw: $body,
        );
    }
}
