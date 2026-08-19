<?php

declare(strict_types=1);

namespace MailQueue\Support;

/**
 * Narrow `mixed` values (JSON-decoded payloads, PDO fetch results, CLI
 * option values, ...) into a concrete type without a blind (string)/(int)
 * cast or array access on `mixed` - PHPStan level 9 treats those as
 * unsound, since `mixed` may not even be scalar/array (casting an array to
 * string throws; array access on a non-array silently returns null at
 * runtime but is not provably safe statically).
 */
final class Scalars
{
    public static function string(mixed $value, string $default = ''): string
    {
        return is_scalar($value) ? (string) $value : $default;
    }

    public static function int(mixed $value, int $default = 0): int
    {
        return is_scalar($value) ? (int) $value : $default;
    }

    /**
     * @return array<array-key, mixed>
     */
    public static function array(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    /**
     * A JSON-decoded/PDO-fetched array where every key and value must be a
     * string (headers, single-level string maps). Non-string keys/values
     * are dropped rather than coerced, so a malformed payload degrades to
     * "missing that entry" instead of silently stringifying garbage.
     *
     * @return array<string, string>
     */
    public static function stringMap(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $result = [];
        foreach ($value as $key => $item) {
            if (is_string($key) && is_string($item)) {
                $result[$key] = $item;
            }
        }

        return $result;
    }

    /**
     * Same as {@see stringMap()}, but values can be any type (arbitrary
     * metadata) - only keys are constrained to string.
     *
     * @return array<string, mixed>
     */
    public static function stringKeyedArray(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $result = [];
        foreach ($value as $key => $item) {
            if (is_string($key)) {
                $result[$key] = $item;
            }
        }

        return $result;
    }
}
