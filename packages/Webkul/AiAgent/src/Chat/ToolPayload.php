<?php

namespace Webkul\AiAgent\Chat;

use Stringable;

/**
 * Reads the JSON envelope a PIM tool returns from handle().
 */
final class ToolPayload
{
    /**
     * Decode a tool result into its array payload, or null when it is not JSON.
     *
     * @return array<string, mixed>|null
     */
    public static function decode(mixed $raw): ?array
    {
        if (is_array($raw)) {
            return $raw;
        }

        if (! is_string($raw) && ! $raw instanceof Stringable) {
            return null;
        }

        $decoded = json_decode((string) $raw, true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Whether the payload reports that data was changed.
     *
     * An error, an explicit `mutated: false`, an `error…` status or `updated: 0`
     * all mean nothing was written.
     *
     * @param  array<string, mixed>|null  $payload
     */
    public static function reportsMutation(?array $payload): bool
    {
        if ($payload === null || isset($payload['error']) || ($payload['mutated'] ?? null) === false) {
            return false;
        }

        $result = is_array($payload['result'] ?? null) ? $payload['result'] : [];

        if (is_string($result['status'] ?? null) && str_starts_with(strtolower($result['status']), 'error')) {
            return false;
        }

        return ! is_numeric($result['updated'] ?? null) || $result['updated'] >= 1;
    }
}
