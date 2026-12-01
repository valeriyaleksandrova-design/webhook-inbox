<?php

namespace Tests\Feature;

use App\Models\Endpoint;
use App\Models\WebhookEvent;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_renders_with_seeded_endpoints(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->get('/')
            ->assertOk()
            ->assertSee('Outreach replies')
            ->assertSee('Duplicates blocked');
    }

    public function test_test_button_shows_dedup_in_action(): void
    {
        Queue::fake();
        $this->seed(DatabaseSeeder::class);
        $endpoint = Endpoint::where('slug', 'outreach-replies')->first();

        $this->post("/endpoints/{$endpoint->slug}/test", ['same' => 1])->assertRedirect();
        $this->post("/endpoints/{$endpoint->slug}/test", ['same' => 1])
            ->assertSessionHas('flash', fn ($m) => str_contains($m, 'Duplicate blocked'));

        $this->assertSame(1, WebhookEvent::count());
        $this->get("/endpoints/{$endpoint->slug}")->assertOk()->assertSee('contact_replied_linkedin_message');
        $this->get('/events/'.WebhookEvent::first()->id)->assertOk()->assertSee('Payload');
    }

    public function test_endpoint_can_be_created_from_the_form(): void
    {
        $this->post('/endpoints', [
            'name' => 'Make scenario',
            'forward_url' => 'https://hook.make.test/abc',
            'dedup_fields' => 'contact.uuid, message.id',
        ])->assertRedirect('/endpoints/make-scenario');

        $this->assertSame(['contact.uuid', 'message.id'], Endpoint::first()->dedup_fields);
    }

    public function test_dashboard_requires_login_when_a_password_is_set(): void
    {
        config(['inbox.dashboard_password' => 'pw']);

        $this->get('/')->assertStatus(401);
        $this->get('/', ['Authorization' => 'Basic '.base64_encode('admin:pw')])->assertOk();
    }

    public function test_receive_urls_stay_public_when_the_dashboard_is_locked(): void
    {
        Queue::fake();
        config(['inbox.dashboard_password' => 'pw']);
        Endpoint::create(['name' => 'T', 'slug' => 't']);

        $this->postJson('/hooks/t', ['a' => 1])->assertStatus(202);
    }

    public function test_mock_receiver_fails_n_times_then_succeeds(): void
    {
        $headers = ['Idempotency-Key' => 'k1'];

        $this->postJson('/mock/flaky/2', [], $headers)->assertStatus(503);
        $this->postJson('/mock/flaky/2', [], $headers)->assertStatus(503);
        $this->postJson('/mock/flaky/2', [], $headers)->assertOk();
    }
}
