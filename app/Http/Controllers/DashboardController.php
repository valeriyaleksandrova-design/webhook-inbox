<?php

namespace App\Http\Controllers;

use App\Jobs\ForwardWebhook;
use App\Models\Delivery;
use App\Models\Endpoint;
use App\Models\WebhookEvent;
use App\Support\Inbox;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $endpoints = Endpoint::query()
            ->withCount([
                'events',
                'events as delivered_count' => fn ($q) => $q->where('status', WebhookEvent::STATUS_DELIVERED),
                'events as failed_count' => fn ($q) => $q->where('status', WebhookEvent::STATUS_FAILED),
            ])
            ->withSum('events as duplicates_blocked', 'duplicate_count')
            ->orderBy('name')
            ->get();

        $stats = [
            'events' => WebhookEvent::count(),
            'duplicates' => (int) WebhookEvent::sum('duplicate_count'),
            'delivered' => WebhookEvent::where('status', WebhookEvent::STATUS_DELIVERED)->count(),
            'failed' => WebhookEvent::where('status', WebhookEvent::STATUS_FAILED)->count(),
            'retries' => Delivery::where('attempt', '>', 1)->count(),
        ];

        $recent = WebhookEvent::with('endpoint')->latest('id')->limit(15)->get();

        return view('inbox.dashboard', compact('endpoints', 'stats', 'recent'));
    }

    public function storeEndpoint(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'forward_url' => ['nullable', 'url', 'max:500'],
            'signing_secret' => ['nullable', 'string', 'max:200'],
            'idempotency_header' => ['nullable', 'string', 'max:80'],
            'dedup_fields' => ['nullable', 'string', 'max:500'],
            'max_attempts' => ['nullable', 'integer', 'min:1', 'max:10'],
        ]);

        $slug = Str::slug($data['name']);
        if (Endpoint::where('slug', $slug)->exists()) {
            $slug .= '-'.Str::lower(Str::random(4));
        }

        $endpoint = Endpoint::create([
            'name' => $data['name'],
            'slug' => $slug,
            'forward_url' => $data['forward_url'] ?? null,
            'signing_secret' => $data['signing_secret'] ?? null,
            'idempotency_header' => ($data['idempotency_header'] ?? null) ?: 'Idempotency-Key',
            'dedup_fields' => self::parseFields($data['dedup_fields'] ?? null),
            'max_attempts' => $data['max_attempts'] ?? 4,
        ]);

        return redirect()->route('endpoints.show', $endpoint)->with('flash', 'Endpoint created.');
    }

    public function showEndpoint(Endpoint $endpoint): View
    {
        $events = $endpoint->events()->latest('id')->paginate(25);

        return view('inbox.endpoint', compact('endpoint', 'events'));
    }

    /**
     * Sends a sample event through the exact same pipeline as a real webhook.
     * Pressing it twice with "same event" shows deduplication in action.
     */
    public function sendTest(Request $request, Endpoint $endpoint): RedirectResponse
    {
        $sameAsLast = $request->boolean('same');
        $messageId = $sameAsLast ? 'msg_demo_fixed' : 'msg_'.Str::lower(Str::random(10));

        $body = json_encode([
            'event_type' => 'contact_replied_linkedin_message',
            'contact' => ['uuid' => 'c0ffee00-0000-4000-8000-000000000001', 'name' => 'Demo Contact'],
            'sender_profile' => ['uuid' => '5e4de400-0000-4000-8000-000000000002'],
            'linkedin_message' => [
                'id' => $messageId,
                'type' => 'inbox',
                'text' => $sameAsLast ? 'Sounds interesting, tell me more.' : 'Reply '.$messageId,
                'sent_at' => $sameAsLast ? '2026-12-01T10:00:00Z' : now()->toIso8601String(),
            ],
        ]);

        [$event, $duplicate] = Inbox::ingest($endpoint, ['content-type' => 'application/json'], $body);

        return redirect()->route('endpoints.show', $endpoint)->with(
            'flash',
            $duplicate
                ? "Duplicate blocked: matched event #{$event->id} (seen {$event->duplicate_count}× extra)."
                : "Test event #{$event->id} accepted.",
        );
    }

    public function showEvent(WebhookEvent $event): View
    {
        $event->load(['endpoint', 'deliveries']);

        return view('inbox.event', compact('event'));
    }

    public function replay(WebhookEvent $event): RedirectResponse
    {
        if (! $event->endpoint->forward_url) {
            return back()->with('flash', 'This endpoint has no forward URL.');
        }

        $event->update(['status' => WebhookEvent::STATUS_PENDING]);
        ForwardWebhook::dispatch($event);

        return back()->with('flash', "Event #{$event->id} queued for redelivery.");
    }

    /** @return array<int, string>|null */
    private static function parseFields(?string $raw): ?array
    {
        $fields = collect(preg_split('/[\s,]+/', (string) $raw))
            ->map(fn ($f) => trim($f))
            ->filter()
            ->values()
            ->all();

        return $fields === [] ? null : $fields;
    }
}
