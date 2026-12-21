<?php

declare(strict_types=1);

namespace Fingerly;

/**
 * One identification, in the shape every surface answers it: the event read
 * and list, and the `identification.completed` and `visitor.suspect`
 * webhooks.
 *
 * Every key is always present in the API's answer; a key with no value is
 * null. {@see self::$risk} is null on an unscored event, which must never be
 * read as a score of zero.
 *
 * ```php
 * $event = $fingerly->events->get($requestId)->event;
 * if ($event->visitor->identifiable && SuspectLevel::HIGH === $event->risk?->level) {
 *     // Step up.
 * }
 * ```
 */
final class EventObject
{
    /**
     * @param string               $requestId   identifies this identification; the key event reads use
     * @param string               $projectId   the project of the key that sent the report
     * @param \DateTimeImmutable   $occurredAt  when the identification happened
     * @param string               $environment the environment of the key that sent the report; see {@see Environment}
     * @param null|string          $origin      the page origin a browser sent, such as `https://shop.example.com`.
     *                                          Null when there was none, as from an app
     * @param null|string          $tag         your own reference, as the SDK was given it. Null when none was set
     * @param string               $state       `enriched`, or `unavailable` when the address could not be looked
     *                                          up; see {@see EventState}
     * @param null|string          $stateReason why the event is unavailable; see {@see StateReason}. Null when the
     *                                          state is `enriched`
     * @param null|EventPage       $page        the page the report came from. Null when it named none
     * @param EventVisitor         $visitor     who the visitor is
     * @param null|EventRisk       $risk        the score and its level. Null when the event was not scored
     * @param null|EventSignals    $signals     every signal group and what it found. Null when the event was not
     *                                          scored
     * @param EventDevice          $device      what the report came from
     * @param EventSdk             $sdk         the SDK that sent the report and the key it used
     * @param null|EventNetwork    $network     what is known about the address. Null when the address was unusable
     * @param null|EventVelocity   $velocity    how often this visitor and this address were identified. Null when
     *                                          nothing was counted
     * @param array<string, mixed> $raw         the object exactly as it arrived, so a key the API adds after this
     *                                          SDK was released is still reachable
     */
    public function __construct(
        public readonly string $requestId,
        public readonly string $projectId,
        public readonly \DateTimeImmutable $occurredAt,
        public readonly string $environment,
        public readonly ?string $origin,
        public readonly ?string $tag,
        public readonly string $state,
        public readonly ?string $stateReason,
        public readonly ?EventPage $page,
        public readonly EventVisitor $visitor,
        public readonly ?EventRisk $risk,
        public readonly ?EventSignals $signals,
        public readonly EventDevice $device,
        public readonly EventSdk $sdk,
        public readonly ?EventNetwork $network,
        public readonly ?EventVelocity $velocity,
        public readonly array $raw = [],
    ) {}

    /**
     * Whether the event was scored. Prefer it to a null check on
     * {@see self::$risk}: it states the question. A visitor about whom
     * nothing counted scores 0, while an unscored event has no score at all.
     */
    public function isScored(): bool
    {
        return null !== $this->risk;
    }

    /**
     * Builds an event object from one decoded member.
     *
     * With `$lenient`, for {@see Events::verify()}, an unreadable
     * `occurred_at` reads as the Unix epoch, so the event still comes back
     * with the reason that rejects it.
     *
     * @param array<string, mixed> $body
     * @param string               $at   where the object sits in the response, such as `event` or `data`
     *
     * @throws ApiException if the body is not an event object this SDK can read
     *
     * @internal
     */
    public static function fromArray(array $body, string $at = '', bool $lenient = false): self
    {
        try {
            $occurredAt = Json::requiredTime($body, 'occurred_at', $at);
        } catch (ApiException $e) {
            if (!$lenient) {
                throw $e;
            }
            $occurredAt = new \DateTimeImmutable('@0');
        }

        return new self(
            requestId: Json::requiredString($body, 'request_id', $at),
            projectId: Json::requiredString($body, 'project_id', $at),
            occurredAt: $occurredAt,
            environment: Json::requiredString($body, 'environment', $at),
            origin: Json::requiredNullableString($body, 'origin', $at),
            tag: Json::requiredNullableString($body, 'tag', $at),
            state: Json::requiredString($body, 'state', $at),
            stateReason: Json::requiredNullableString($body, 'state_reason', $at),
            page: EventPage::fromMember(Json::requiredNullableObject($body, 'page', $at), Json::path($at, 'page')),
            visitor: EventVisitor::fromMember(Json::requiredObject($body, 'visitor', $at), Json::path($at, 'visitor')),
            risk: EventRisk::fromMember(Json::requiredNullableObject($body, 'risk', $at), Json::path($at, 'risk')),
            signals: EventSignals::fromMember(Json::requiredNullableObject($body, 'signals', $at), Json::path($at, 'signals')),
            device: EventDevice::fromMember(Json::requiredObject($body, 'device', $at), Json::path($at, 'device')),
            sdk: EventSdk::fromMember(Json::requiredObject($body, 'sdk', $at), Json::path($at, 'sdk')),
            network: EventNetwork::fromMember(Json::requiredNullableObject($body, 'network', $at), Json::path($at, 'network')),
            velocity: EventVelocity::fromMember(Json::requiredNullableObject($body, 'velocity', $at), Json::path($at, 'velocity')),
            raw: $body,
        );
    }
}
