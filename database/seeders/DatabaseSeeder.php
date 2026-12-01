<?php

namespace Database\Seeders;

use App\Models\Endpoint;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Two demo endpoints:
     *  - "Outreach replies": the reply-webhook case with no event id in the payload,
     *    deduplicated by a composite of payload fields.
     *  - "Flaky receiver demo": forwards to the built-in mock that fails twice per
     *    event, so you can watch retries with backoff.
     */
    public function run(): void
    {
        Endpoint::updateOrCreate(['slug' => 'outreach-replies'], [
            'name' => 'Outreach replies',
            'forward_url' => null,
            'idempotency_header' => 'Idempotency-Key',
            'dedup_fields' => [
                'contact.uuid',
                'sender_profile.uuid',
                'linkedin_message.sent_at',
                'linkedin_message.type',
                'linkedin_message.text',
            ],
            'max_attempts' => 4,
        ]);

        Endpoint::updateOrCreate(['slug' => 'flaky-receiver-demo'], [
            'name' => 'Flaky receiver demo',
            'forward_url' => rtrim((string) config('app.url'), '/').'/mock/flaky/2',
            'idempotency_header' => 'Idempotency-Key',
            'dedup_fields' => null,
            'max_attempts' => 4,
        ]);
    }
}
