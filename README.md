# Webhook Inbox

A small Laravel app that sits between a webhook **sender** and the place you actually want the data to go (Slack, Make, n8n, your own API). It makes webhooks boring in the good way:

- **Receive once.** Every incoming webhook is stored, and duplicates are blocked: by the sender's idempotency key if it sends one, otherwise by a composite of payload fields you choose, otherwise by a hash of the body.
- **Deliver reliably.** Accepted events go through a queue and are forwarded with retries and backoff. 5xx, 408, 429 and network errors are retried; other 4xx answers are treated as permanent.
- **See everything.** A dashboard shows each event, how it was deduplicated, every delivery attempt with status code and timing, and lets you replay a delivery.

**Live demo:** https://webhook-inbox-production-ygqbbl.laravel.cloud — running on Laravel Cloud (Singapore) with Serverless Postgres and a queue worker. The dashboard is behind basic auth; credentials on request.

![Dashboard: one unique event, one duplicate blocked](docs/screenshots/dashboard.png)

![Latest events: one reply deduplicated by payload fields, one delivered on the 3rd attempt after two 503s](docs/screenshots/events.png)

## Why I built it

I work in Customer Success for a sales-automation platform, and a recurring client problem is reply webhooks that arrive without an event id. When the sender retries, or the same reply is delivered twice, downstream tools such as CRMs, Slack channels and Make scenarios end up with duplicates. The usual answer is "make your receiver idempotent", which is easy to say to a client and hard for them to do.

This project is that answer made concrete: a drop-in inbox in front of the receiver that dedupes on a composite key (contact + sender + sent_at + message type + text), forwards each event exactly once on success, and keeps a visible audit trail when something fails.

## How it works

```
sender ──POST /hooks/{slug}──▶ ReceiveWebhookController
                                  │  verify signature (optional HMAC)
                                  │  DedupKey: header → fields → body hash
                                  │  INSERT … unique(endpoint_id, dedup_key)
                                  │      ├─ new  → 202 accepted, dispatch ForwardWebhook
                                  │      └─ dupe → 200 duplicate, count it, don't forward
                                  ▼
                           queue: ForwardWebhook ──POST──▶ forward_url
                                  retries: 10s / 30s / 90s
                                  every attempt saved as a Delivery
```

The database unique index is what makes deduplication safe under concurrency: two copies of the same event arriving at the same moment can't both be inserted.

| Piece | File |
| --- | --- |
| Receive endpoint | `app/Http/Controllers/ReceiveWebhookController.php` |
| Store-once logic | `app/Support/Inbox.php` |
| Dedup key rules | `app/Support/DedupKey.php` |
| HMAC signatures | `app/Support/Signature.php` |
| Delivery and retry policy | `app/Jobs/ForwardWebhook.php` |
| Flaky receiver for demos | `app/Http/Controllers/MockReceiverController.php` |
| Dashboard | `app/Http/Controllers/DashboardController.php`, `resources/views/inbox/*` |
| Tests | `tests/Feature/*` |

## Try it

The seeder creates two endpoints:

- **Outreach replies** dedupes reply webhooks on `contact.uuid`, `sender_profile.uuid`, `linkedin_message.sent_at`, `linkedin_message.type` and `linkedin_message.text`. On its page, press **Send the same event again** twice and watch the duplicate get blocked.
- **Flaky receiver demo** forwards to `/mock/flaky/2`, a built-in receiver that fails twice per event and then succeeds. Send a test event, then open it to see attempts 1 and 2 fail with 503 and attempt 3 succeed. You need a queue worker running for this one.

From a terminal:

```bash
curl -X POST https://YOUR-APP/hooks/outreach-replies \
  -H 'Content-Type: application/json' \
  -H 'Idempotency-Key: evt_123' \
  -d '{"event_type":"demo","hello":"world"}'
# → 202 {"status":"accepted"}   then the same again → 200 {"status":"duplicate"}
```

## Run locally

Requires PHP 8.3+ and Composer.

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan serve            # dashboard on http://localhost:8000
php artisan queue:work       # in a second terminal: delivers queued events
php artisan test             # the test suite
```

## Deploy to Laravel Cloud

1. In Laravel Cloud, choose **+ New application**, connect GitHub and pick this repository.
2. **Database:** on the environment's infrastructure canvas, add a Postgres or MySQL database. Cloud injects the connection variables. SQLite is not suitable here because the disk is not persistent.
3. **Build command:** `composer install --no-dev --optimize-autoloader`. There is no `npm` step because the app has no frontend build.
4. **Deploy command:** `php artisan migrate --force && php artisan db:seed --force`
5. **Environment variables:**
   - `APP_KEY`: generate it with `php artisan key:generate --show`.
   - `DASHBOARD_PASSWORD`: required on a public URL. `DASHBOARD_USER` defaults to `admin`.
   - `QUEUE_CONNECTION=database` unless you use Cloud's managed queue.
6. **Queue worker:** add a background process running `php artisan queue:work --sleep=1`, or turn on a managed queue. If **Scale to Zero** is enabled, use a managed queue or keep a worker cluster awake, because queued jobs don't wake a sleeping environment.
7. Click **Deploy**, then open the app URL and log in.

## What I'd add next

- Per-endpoint rate limiting and a circuit breaker when a receiver is down for a long time.
- Filtering and search across events, plus CSV export.
- A dead-letter view that can replay many events at once.
- Fan-out, where one incoming event is forwarded to several destinations, each with its own delivery log.
