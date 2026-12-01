<?php

namespace App\Support;

use App\Models\Endpoint;

/**
 * Works out the idempotency key for an incoming webhook, in order of preference:
 *
 *  1. header     - the sender passed its own key (e.g. Idempotency-Key). Best case.
 *  2. fields     - no key from the sender, so we build one from payload fields that
 *                  together identify the event (e.g. contact + sender + sent_at + text).
 *  3. body_hash  - last resort: identical bodies are treated as the same event.
 */
class DedupKey
{
    /**
     * @param  array<string, string|null>  $headers  lower-cased header names
     * @return array{0: string, 1: string} [key, source]
     */
    public static function for(Endpoint $endpoint, array $headers, ?array $payload, string $rawBody): array
    {
        $header = strtolower($endpoint->idempotency_header ?: 'Idempotency-Key');
        $fromHeader = $headers[$header] ?? null;

        if (is_string($fromHeader) && trim($fromHeader) !== '') {
            return [hash('sha256', 'h:'.trim($fromHeader)), 'header'];
        }

        $fields = $endpoint->dedup_fields ?? [];

        if ($payload !== null && $fields !== []) {
            $values = [];
            foreach ($fields as $field) {
                $values[$field] = data_get($payload, $field);
            }

            // Only trust the composite key if at least one field was actually present.
            if (array_filter($values, fn ($v) => $v !== null) !== []) {
                return [hash('sha256', 'f:'.json_encode($values)), 'fields'];
            }
        }

        return [hash('sha256', 'b:'.$rawBody), 'body_hash'];
    }
}
