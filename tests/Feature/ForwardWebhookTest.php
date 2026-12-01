<?php

namespace Tests\Feature;

use App\Jobs\ForwardWebhook;
use App\Models\Endpoint;
use App\Models\WebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class ForwardWebhookTest extends TestCase
{
    use RefreshDatabase;

    private function event(): WebhookEvent
    {
        $endpoint = Endpoint::create([
            'name' => 'Test',
            'slug' => 'test',
            'forward_url' => 'https://receiver.test/hook',
            'max_attempts' => 4,
        ]);

        return $endpoint->events()->create([
            'dedup_key' => str_repeat('a', 64),
            'dedup_source' => 'header',
            'headers' => [],
            'payload' => ['event_type' => 'demo'],
            'raw_body' => '{"event_type":"demo"}',
            'status' => WebhookEvent::STATUS_PENDING,
        ]);
    }

    public function test_a_2xx_marks_the_event_delivered_and_passes_the_key_downstream(): void
    {
        Http::fake(['receiver.test/*' => Http::response(['ok' => true], 200)]);
        $event = $this->event();

        (new ForwardWebhook($event))->handle();

        $event->refresh();
        $this->assertSame(WebhookEvent::STATUS_DELIVERED, $event->status);
        $this->assertCount(1, $event->deliveries);
        $this->assertTrue($event->deliveries->first()->succeeded);

        Http::assertSent(fn (Request $r) => $r->header('Idempotency-Key')[0] === $event->dedup_key
            && $r->body() === '{"event_type":"demo"}');
    }

    public function test_a_5xx_is_recorded_and_thrown_so_the_queue_retries(): void
    {
        Http::fake(['receiver.test/*' => Http::response('down', 503)]);
        $event = $this->event();

        try {
            (new ForwardWebhook($event))->handle();
            $this->fail('Expected the job to throw for a retryable status.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('503', $e->getMessage());
        }

        $event->refresh();
        $this->assertSame(WebhookEvent::STATUS_PENDING, $event->status);
        $this->assertSame(503, $event->deliveries->first()->status_code);
    }

    public function test_a_4xx_is_permanent_and_not_retried(): void
    {
        Http::fake(['receiver.test/*' => Http::response('bad request', 400)]);
        $event = $this->event();

        (new ForwardWebhook($event))->handle(); // no exception = no retry

        $this->assertSame(WebhookEvent::STATUS_FAILED, $event->refresh()->status);
    }

    public function test_a_429_is_retried(): void
    {
        Http::fake(['receiver.test/*' => Http::response('slow down', 429)]);

        $this->expectException(RuntimeException::class);
        (new ForwardWebhook($this->event()))->handle();
    }

    public function test_retry_policy_comes_from_the_endpoint_and_config(): void
    {
        $job = new ForwardWebhook($this->event());

        $this->assertSame(4, $job->tries());
        $this->assertSame([10, 30, 90], $job->backoff());
    }

    public function test_an_already_delivered_event_is_not_sent_again(): void
    {
        Http::fake();
        $event = $this->event();
        $event->update(['status' => WebhookEvent::STATUS_DELIVERED]);

        (new ForwardWebhook($event))->handle();

        Http::assertNothingSent();
    }
}
