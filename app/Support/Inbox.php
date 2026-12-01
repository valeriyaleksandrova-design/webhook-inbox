<?php

namespace App\Support;

use App\Jobs\ForwardWebhook;
use App\Models\Endpoint;
use App\Models\WebhookEvent;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * The single entry point for an incoming webhook: store it once, then hand it
 * to the queue for delivery. Used by the public receive URL and by the
 * dashboard's "send test event" button.
 */
class Inbox
{
    /**
     * @param  array<string, string|null>  $headers  lower-cased header names
     * @return array{0: WebhookEvent, 1: bool} [event, isDuplicate]
     */
    public static function ingest(Endpoint $endpoint, array $headers, string $rawBody): array
    {
        $payload = json_decode($rawBody, true);
        $payload = is_array($payload) ? $payload : null;

        [$key, $source] = DedupKey::for($endpoint, $headers, $payload, $rawBody);

        try {
            $event = $endpoint->events()->create([
                'dedup_key' => $key,
                'dedup_source' => $source,
                'headers' => self::storableHeaders($headers),
                'payload' => $payload,
                'raw_body' => $rawBody,
                'status' => $endpoint->forward_url ? WebhookEvent::STATUS_PENDING : WebhookEvent::STATUS_SKIPPED,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Same event seen before: count it, don't store or forward it again.
            $existing = $endpoint->events()->where('dedup_key', $key)->firstOrFail();
            $existing->increment('duplicate_count', 1, ['last_duplicate_at' => now()]);

            return [$existing->refresh(), true];
        }

        if ($endpoint->forward_url) {
            ForwardWebhook::dispatch($event);
        }

        return [$event, false];
    }

    /**
     * @param  array<string, string|null>  $headers
     * @return array<string, string|null>
     */
    private static function storableHeaders(array $headers): array
    {
        $redacted = config('inbox.redacted_headers', []);

        return collect($headers)
            ->reject(fn ($value, $name) => in_array($name, $redacted, true))
            ->all();
    }
}
