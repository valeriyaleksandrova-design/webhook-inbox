@extends('inbox.layout')

@section('title', $endpoint->name.' · Webhook Inbox')

@section('content')
    <p><a href="{{ route('dashboard') }}">← Overview</a></p>
    <h1>{{ $endpoint->name }}</h1>

    <div class="card">
        <table>
            <tr><th>Receive URL</th><td><code>POST {{ $endpoint->receiveUrl() }}</code></td></tr>
            <tr><th>Forwards to</th><td>{{ $endpoint->forward_url ?: 'nothing — events are stored only' }}</td></tr>
            <tr><th>Dedup</th><td>
                Header <code>{{ $endpoint->idempotency_header }}</code>
                @if ($endpoint->dedup_fields)
                    → else fields <code>{{ implode(', ', $endpoint->dedup_fields) }}</code>
                @endif
                → else hash of the body
            </td></tr>
            <tr><th>Signature check</th><td>{{ $endpoint->signing_secret ? 'on (X-Signature: sha256=…)' : 'off' }}</td></tr>
            <tr><th>Max attempts</th><td>{{ $endpoint->max_attempts }}, backoff {{ implode('s / ', config('inbox.backoff')) }}s</td></tr>
        </table>
        <div style="margin-top:12px">
            <form class="inline" method="post" action="{{ route('endpoints.test', $endpoint) }}">
                @csrf
                <button class="primary" type="submit">Send a new test event</button>
            </form>
            <form class="inline" method="post" action="{{ route('endpoints.test', $endpoint) }}">
                @csrf
                <input type="hidden" name="same" value="1">
                <button type="submit">Send the same event again</button>
            </form>
        </div>
        <p class="muted">Try it from a terminal:</p>
<pre>curl -X POST {{ $endpoint->receiveUrl() }} \
  -H 'Content-Type: application/json' \
  -H '{{ $endpoint->idempotency_header }}: evt_123' \
  -d '{"event_type":"demo","hello":"world"}'</pre>
    </div>

    <h2>Events</h2>
    <div class="card">
        @include('inbox._events', ['events' => $events])
        @if ($events->hasPages())
            <p>
                @if ($events->previousPageUrl())<a href="{{ $events->previousPageUrl() }}">← Newer</a>@endif
                <span class="muted">Page {{ $events->currentPage() }} of {{ $events->lastPage() }}</span>
                @if ($events->nextPageUrl())<a href="{{ $events->nextPageUrl() }}">Older →</a>@endif
            </p>
        @endif
    </div>
@endsection
