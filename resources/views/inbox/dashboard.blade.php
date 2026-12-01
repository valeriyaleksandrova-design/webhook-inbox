@extends('inbox.layout')

@section('content')
    <h1>Overview</h1>
    <p class="muted">Every webhook is stored once, deduplicated, and forwarded with retries.</p>

    <div class="tiles">
        <div class="card tile"><div class="n">{{ number_format($stats['events']) }}</div><div class="l">Unique events</div></div>
        <div class="card tile"><div class="n">{{ number_format($stats['duplicates']) }}</div><div class="l">Duplicates blocked</div></div>
        <div class="card tile"><div class="n">{{ number_format($stats['delivered']) }}</div><div class="l">Delivered</div></div>
        <div class="card tile"><div class="n">{{ number_format($stats['retries']) }}</div><div class="l">Retry attempts</div></div>
        <div class="card tile"><div class="n">{{ number_format($stats['failed']) }}</div><div class="l">Failed</div></div>
    </div>

    <h2>Endpoints</h2>
    <div class="card">
        @if ($endpoints->isEmpty())
            <p class="muted">No endpoints yet. Create one below.</p>
        @else
            <table>
                <tr><th>Name</th><th>Receive URL</th><th>Forwards to</th><th>Events</th><th>Delivered</th><th>Duplicates blocked</th><th>Failed</th></tr>
                @foreach ($endpoints as $endpoint)
                    <tr>
                        <td><a href="{{ route('endpoints.show', $endpoint) }}">{{ $endpoint->name }}</a></td>
                        <td><code>{{ $endpoint->receiveUrl() }}</code></td>
                        <td class="muted">{{ $endpoint->forward_url ?: '—' }}</td>
                        <td>{{ $endpoint->events_count }}</td>
                        <td>{{ $endpoint->delivered_count }}</td>
                        <td>{{ (int) $endpoint->duplicates_blocked }}</td>
                        <td>{{ $endpoint->failed_count }}</td>
                    </tr>
                @endforeach
            </table>
        @endif
    </div>

    <h2>New endpoint</h2>
    <form class="card" method="post" action="{{ route('endpoints.store') }}">
        @csrf
        <div class="grid2">
            <div>
                <label>Name</label>
                <input name="name" required placeholder="GetSales replies" value="{{ old('name') }}">
            </div>
            <div>
                <label>Forward to (URL, optional)</label>
                <input name="forward_url" placeholder="https://hook.make.com/... or {{ url('/mock/flaky/2') }}" value="{{ old('forward_url') }}">
            </div>
            <div>
                <label>Dedup fields (when the sender has no event id), comma separated</label>
                <input name="dedup_fields" placeholder="contact.uuid, sender_profile.uuid, linkedin_message.sent_at" value="{{ old('dedup_fields') }}">
            </div>
            <div>
                <label>Signing secret (optional, checks X-Signature: sha256=…)</label>
                <input name="signing_secret" value="">
            </div>
            <div>
                <label>Idempotency header</label>
                <input name="idempotency_header" placeholder="Idempotency-Key" value="{{ old('idempotency_header') }}">
            </div>
            <div>
                <label>Max delivery attempts</label>
                <input name="max_attempts" type="number" min="1" max="10" placeholder="4" value="{{ old('max_attempts') }}">
            </div>
        </div>
        <p><button class="primary" type="submit">Create endpoint</button></p>
    </form>

    <h2>Latest events</h2>
    <div class="card">
        @include('inbox._events', ['events' => $recent, 'showEndpoint' => true])
    </div>
@endsection
