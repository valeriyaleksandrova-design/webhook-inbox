<?php

namespace Tests\Feature;

use App\Jobs\ForwardWebhook;
use App\Models\Endpoint;
use App\Models\WebhookEvent;
use App\Support\Signature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ReceiveWebhookTest extends TestCase
{
    use RefreshDatabase;

    private function endpoint(array $attrs = []): Endpoint
    {
        return Endpoint::create(array_merge([
            'name' => 'Test',
            'slug' => 'test',
            'forward_url' => 'https://receiver.test/hook',
            'idempotency_header' => 'Idempotency-Key',
            'max_attempts' => 4,
        ], $attrs));
    }

    public function test_it_accepts_stores_and_queues_a_webhook(): void
    {
        Queue::fake();
        $this->endpoint();

        $this->postJson('/hooks/test', ['event_type' => 'demo'], ['Idempotency-Key' => 'evt_1'])
            ->assertStatus(202)
            ->assertJson(['status' => 'accepted']);

        $this->assertSame(1, WebhookEvent::count());
        $this->assertSame('header', WebhookEvent::first()->dedup_source);
        Queue::assertPushed(ForwardWebhook::class, 1);
    }

    public function test_same_idempotency_key_is_stored_and_forwarded_only_once(): void
    {
        Queue::fake();
        $this->endpoint();

        $this->postJson('/hooks/test', ['n' => 1], ['Idempotency-Key' => 'evt_1'])->assertStatus(202);
        $this->postJson('/hooks/test', ['n' => 2], ['Idempotency-Key' => 'evt_1'])
            ->assertStatus(200)
            ->assertJson(['status' => 'duplicate']);

        $this->assertSame(1, WebhookEvent::count());
        $this->assertSame(1, WebhookEvent::first()->duplicate_count);
        Queue::assertPushed(ForwardWebhook::class, 1);
    }

    public function test_without_a_key_it_dedupes_on_configured_payload_fields(): void
    {
        Queue::fake();
        $this->endpoint(['dedup_fields' => ['contact.uuid', 'message.sent_at', 'message.text']]);

        $reply = ['contact' => ['uuid' => 'c1'], 'message' => ['sent_at' => '2026-12-01T10:00:00Z', 'text' => 'Hi']];

        // Same reply delivered twice, with a field we don't key on changing (e.g. a retry counter).
        $this->postJson('/hooks/test', $reply + ['delivery_attempt' => 1])->assertStatus(202);
        $this->postJson('/hooks/test', $reply + ['delivery_attempt' => 2])->assertJson(['status' => 'duplicate']);

        // A genuinely different reply is a new event.
        $other = $reply;
        $other['message']['text'] = 'Different';
        $this->postJson('/hooks/test', $other)->assertStatus(202);

        $this->assertSame(2, WebhookEvent::count());
        $this->assertSame('fields', WebhookEvent::first()->dedup_source);
    }

    public function test_it_falls_back_to_a_body_hash(): void
    {
        Queue::fake();
        $this->endpoint();

        $this->postJson('/hooks/test', ['a' => 1])->assertStatus(202);
        $this->postJson('/hooks/test', ['a' => 1])->assertJson(['status' => 'duplicate']);
        $this->postJson('/hooks/test', ['a' => 2])->assertStatus(202);

        $this->assertSame(2, WebhookEvent::count());
        $this->assertSame('body_hash', WebhookEvent::first()->dedup_source);
    }

    public function test_signed_endpoints_reject_bad_signatures(): void
    {
        Queue::fake();
        $this->endpoint(['signing_secret' => 's3cret']);
        $body = json_encode(['event_type' => 'demo']);

        $this->call('POST', '/hooks/test', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIGNATURE' => 'sha256=wrong',
        ], $body)->assertStatus(401);

        $this->call('POST', '/hooks/test', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIGNATURE' => Signature::sign($body, 's3cret'),
        ], $body)->assertStatus(202);

        $this->assertSame(1, WebhookEvent::count());
    }

    public function test_sensitive_headers_are_not_stored(): void
    {
        Queue::fake();
        $this->endpoint();

        $this->postJson('/hooks/test', ['a' => 1], ['Authorization' => 'Bearer secret-token']);

        $this->assertArrayNotHasKey('authorization', WebhookEvent::first()->headers);
    }

    public function test_endpoints_without_forward_url_store_only(): void
    {
        Queue::fake();
        $this->endpoint(['forward_url' => null]);

        $this->postJson('/hooks/test', ['a' => 1])->assertStatus(202);

        $this->assertSame(WebhookEvent::STATUS_SKIPPED, WebhookEvent::first()->status);
        Queue::assertNothingPushed();
    }

    public function test_unknown_endpoint_is_404(): void
    {
        $this->postJson('/hooks/nope', ['a' => 1])->assertNotFound();
    }
}
