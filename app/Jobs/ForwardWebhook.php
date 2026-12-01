<?php

namespace App\Jobs;

use App\Models\Delivery;
use App\Models\WebhookEvent;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Delivers one stored event to its endpoint's forward_url.
 *
 * Retry policy:
 *  - 2xx                         -> delivered, done.
 *  - 5xx, 408, 429, network error -> retryable: throw, the queue retries with backoff.
 *  - other 4xx                   -> permanent: the receiver rejected it, retrying won't help.
 */
class ForwardWebhook implements ShouldQueue
{
    use Queueable;

    public int $timeout = 30;

    public function __construct(public WebhookEvent $event) {}

    public function tries(): int
    {
        return max(1, (int) $this->event->endpoint->max_attempts);
    }

    /** @return array<int, int> */
    public function backoff(): array
    {
        return config('inbox.backoff', [10, 30, 90]);
    }

    public function handle(): void
    {
        $event = $this->event->fresh(['endpoint']);

        if ($event === null || $event->status === WebhookEvent::STATUS_DELIVERED) {
            return; // already done (e.g. a replay raced a retry)
        }

        $attempt = $this->attempts();
        $started = hrtime(true);

        try {
            $response = Http::timeout(config('inbox.forward_timeout', 15))
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'User-Agent' => 'webhook-inbox/1.0',
                    'X-Inbox-Event-Id' => (string) $event->id,
                    'X-Inbox-Attempt' => (string) $attempt,
                    // Pass our key downstream so the receiver can dedupe too.
                    'Idempotency-Key' => $event->dedup_key,
                ])
                ->withBody($event->raw_body, 'application/json')
                ->post($event->endpoint->forward_url);
        } catch (ConnectionException $e) {
            $this->record($event, $attempt, null, null, $e->getMessage(), $started, false);

            throw $e; // network problem: retry
        }

        $status = $response->status();
        $ok = $response->successful();

        $this->record($event, $attempt, $status, Str::limit($response->body(), 500), null, $started, $ok);

        if ($ok) {
            $event->update(['status' => WebhookEvent::STATUS_DELIVERED, 'delivered_at' => now()]);

            return;
        }

        if ($response->serverError() || in_array($status, [408, 429], true)) {
            throw new RuntimeException("Receiver answered HTTP {$status}, will retry.");
        }

        // Permanent client error: stop here.
        $event->update(['status' => WebhookEvent::STATUS_FAILED]);
    }

    public function failed(?Throwable $exception): void
    {
        $this->event->refresh()->update(['status' => WebhookEvent::STATUS_FAILED]);
    }

    private function record(
        WebhookEvent $event,
        int $attempt,
        ?int $status,
        ?string $excerpt,
        ?string $error,
        int $started,
        bool $ok,
    ): void {
        Delivery::create([
            'webhook_event_id' => $event->id,
            'attempt' => $attempt,
            'status_code' => $status,
            'response_excerpt' => $excerpt,
            'error' => $error ? Str::limit($error, 500) : null,
            'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
            'succeeded' => $ok,
        ]);

        $event->update(['attempts' => $attempt]);
    }
}
