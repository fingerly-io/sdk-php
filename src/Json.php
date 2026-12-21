<?php

declare(strict_types=1);

namespace Fingerly;

/**
 * Reads fields out of a decoded response without trusting their shape.
 *
 * A response that is not what this SDK expects is an {@see ApiException}, not
 * a `TypeError` thrown from inside a constructor. The message says which field
 * disagreed and never quotes its value, because the value is response content.
 *
 * @internal
 */
final class Json
{
    /**
     * Decodes a response body.
     *
     * @return array<string, mixed>
     *
     * @throws ApiException if the body is not a JSON object
     */
    public static function decode(string $body, int $status = 200): array
    {
        try {
            $decoded = json_decode($body, true, 64, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new ApiException($status, 'invalid_response');
        }
        if (!is_array($decoded) || array_is_list($decoded)) {
            throw new ApiException($status, 'invalid_response');
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    /**
     * @param array<string, mixed> $body
     *
     * @throws ApiException
     */
    public static function string(array $body, string $field): string
    {
        $value = $body[$field] ?? null;
        if (!is_string($value)) {
            throw new ApiException(200, 'invalid_response', ['field' => $field]);
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $body
     */
    public static function nullableString(array $body, string $field): ?string
    {
        $value = $body[$field] ?? null;

        return is_string($value) && '' !== $value ? $value : null;
    }

    /**
     * Reads a score, keeping null distinct from zero.
     *
     * @param array<string, mixed> $body
     */
    public static function nullableInt(array $body, string $field): ?int
    {
        $value = $body[$field] ?? null;

        return is_int($value) ? $value : null;
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return null|array<string, mixed>
     */
    public static function nullableArray(array $body, string $field): ?array
    {
        $value = $body[$field] ?? null;
        if (!is_array($value)) {
            return null;
        }

        /** @var array<string, mixed> $value */
        return $value;
    }

    /**
     * Parses an RFC 3339 timestamp.
     *
     * @param array<string, mixed> $body
     *
     * @throws ApiException if the field is missing or is not a timestamp
     */
    public static function timestamp(array $body, string $field): \DateTimeImmutable
    {
        $value = self::string($body, $field);

        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception) {
            throw new ApiException(200, 'invalid_response', ['field' => $field]);
        }
    }

    // The readers below are for shapes in which every key is always present,
    // null when it has no value: the event object and what carries it. A
    // missing key is an invalid response, as is a value of the wrong type. `$at`
    // is where the object sits in the body, such as `event.visitor`, so the
    // error names the full path of the field that disagreed.

    /**
     * @param array<string, mixed> $body
     *
     * @throws ApiException if the key is missing or not a string
     */
    public static function requiredString(array $body, string $field, string $at = ''): string
    {
        $value = self::member($body, $field, $at);
        if (!is_string($value)) {
            throw self::invalid($field, $at);
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $body
     *
     * @throws ApiException if the key is missing, or neither null nor a string
     */
    public static function requiredNullableString(array $body, string $field, string $at = ''): ?string
    {
        $value = self::member($body, $field, $at);
        if (null !== $value && !is_string($value)) {
            throw self::invalid($field, $at);
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $body
     *
     * @throws ApiException if the key is missing or not an integer
     */
    public static function requiredInt(array $body, string $field, string $at = ''): int
    {
        $value = self::member($body, $field, $at);
        if (!is_int($value)) {
            throw self::invalid($field, $at);
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $body
     *
     * @throws ApiException if the key is missing, or neither null nor an integer
     */
    public static function requiredNullableInt(array $body, string $field, string $at = ''): ?int
    {
        $value = self::member($body, $field, $at);
        if (null !== $value && !is_int($value)) {
            throw self::invalid($field, $at);
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $body
     *
     * @throws ApiException if the key is missing or not a boolean
     */
    public static function requiredBool(array $body, string $field, string $at = ''): bool
    {
        $value = self::member($body, $field, $at);
        if (!is_bool($value)) {
            throw self::invalid($field, $at);
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     *
     * @throws ApiException if the key is missing or not an object
     */
    public static function requiredObject(array $body, string $field, string $at = ''): array
    {
        $value = self::requiredNullableObject($body, $field, $at);
        if (null === $value) {
            throw self::invalid($field, $at);
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return null|array<string, mixed>
     *
     * @throws ApiException if the key is missing, or neither null nor an object
     */
    public static function requiredNullableObject(array $body, string $field, string $at = ''): ?array
    {
        $value = self::member($body, $field, $at);
        if (null === $value) {
            return null;
        }
        // An empty object and an empty list decode alike; both read as `{}`.
        if (!is_array($value) || ([] !== $value && array_is_list($value))) {
            throw self::invalid($field, $at);
        }

        /** @var array<string, mixed> $value */
        return $value;
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return list<mixed>
     *
     * @throws ApiException if the key is missing or not a list
     */
    public static function requiredList(array $body, string $field, string $at = ''): array
    {
        $value = self::member($body, $field, $at);
        if (!is_array($value) || !array_is_list($value)) {
            throw self::invalid($field, $at);
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $body
     *
     * @throws ApiException if the key is missing or not an RFC 3339 time
     */
    public static function requiredTime(array $body, string $field, string $at = ''): \DateTimeImmutable
    {
        $value = self::requiredNullableTime($body, $field, $at);
        if (null === $value) {
            throw self::invalid($field, $at);
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $body
     *
     * @throws ApiException if the key is missing, or neither null nor an RFC 3339 time
     */
    public static function requiredNullableTime(array $body, string $field, string $at = ''): ?\DateTimeImmutable
    {
        $value = self::requiredNullableString($body, $field, $at);
        if (null === $value) {
            return null;
        }
        // Stricter than DateTimeImmutable, which also takes words such as
        // `tomorrow` and rolls an impossible date or time over.
        if (1 !== preg_match('/\A(\d{4})-(\d{2})-(\d{2})[Tt](\d{2}):(\d{2}):(\d{2})(\.\d+)?(?:[Zz]|[+-](\d{2}):(\d{2}))\z/', $value, $m)
            || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])
            || (int) $m[4] > 23 || (int) $m[5] > 59 || (int) $m[6] > 59
            || (int) ($m[8] ?? 0) > 23 || (int) ($m[9] ?? 0) > 59) {
            throw self::invalid($field, $at);
        }

        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception) {
            throw self::invalid($field, $at);
        }
    }

    /**
     * Where a member sits in the body: `$at` and `$field` joined by a dot.
     */
    public static function path(string $at, int|string $field): string
    {
        return '' === $at ? (string) $field : $at.'.'.$field;
    }

    /**
     * @param array<string, mixed> $body
     *
     * @throws ApiException if the key is missing
     */
    private static function member(array $body, string $field, string $at): mixed
    {
        if (!array_key_exists($field, $body)) {
            throw self::invalid($field, $at);
        }

        return $body[$field];
    }

    private static function invalid(string $field, string $at): ApiException
    {
        return new ApiException(200, 'invalid_response', ['field' => self::path($at, $field)]);
    }
}
