<?php

declare(strict_types=1);

namespace Fingerly;

/** The page a report came from: `EventObject::$page`. */
final class EventPage
{
    /**
     * @param string $host the page's host, such as `shop.example.com`
     * @param string $path the page's path; `/` when the report named only a host
     */
    public function __construct(
        public readonly string $host,
        public readonly string $path,
    ) {}

    /**
     * @param null|array<string, mixed> $member
     *
     * @throws ApiException if the member is not a page this SDK can read
     *
     * @internal
     */
    public static function fromMember(?array $member, string $at): ?self
    {
        if (null === $member) {
            return null;
        }

        return new self(
            host: Json::requiredString($member, 'host', $at),
            path: Json::requiredString($member, 'path', $at),
        );
    }
}
