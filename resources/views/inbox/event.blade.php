@extends('inbox.layout')

@section('title', 'Event #'.$event->id.' · Webhook Inbox')

@section('content')
    <p><a href="{{ route('endpoints.show', $event->endpoint) }}">← {{ $event->endpoint->name }}</a></p>
    <h1>Event #{{ $event->id }} @include('inbox._status', ['status' => $event->status])</h1>
    <p class="muted">
        Received {{ $event->created_at->toDayDateTimeString() }}
        · dedup by <strong>{{ $event->dedup_source }}</strong>
        @if ($event->duplicate_count)
            · {{ $event->duplicate_count }} duplicate(s) blocked, last {{ $event->last_duplicate_at?->diffForHumans() }}
        @endif
    </p>

    @if ($event->endpoint->forward_url)
        <form method="post" action="{{ route('events.replay', $event) }}">
            @csrf
            <button type="submit">Replay delivery</button>
        </form>
    @endif

    <h2>Delivery attempts</h2>
    <div class="card">
        @if ($event->deliveries->isEmpty())
            <p class="muted">No attempts yet{{ $event->endpoint->forward_url ? ' (waiting for the queue worker)' : '' }}.</p>
        @else
            <table>
                <tr><th>Attempt</th><th>When</th><th>HTTP</th><th>Time</th><th>Result</th><th>Response / error</th></tr>
                @foreach ($event->deliveries as $d)
                    <tr>
                        <td>{{ $d->attempt }}</td>
                        <td class="muted">{{ $d->created_at->format('H:i:s') }}</td>
                        <td>{{ $d->status_code ?? '—' }}</td>
                        <td class="muted">{{ $d->duration_ms }} ms</td>
                        <td>@include('inbox._status', ['status' => $d->succeeded ? 'delivered' : 'failed'])</td>
                        <td><code>{{ $d->error ?? $d->response_excerpt }}</code></td>
                    </tr>
                @endforeach
            </table>
        @endif
    </div>

    <h2>Payload</h2>
    <pre>{{ $event->payload ? json_encode($event->payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : $event->raw_body }}</pre>

    <h2>Headers</h2>
    <pre>{{ json_encode($event->headers, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>

    <p class="muted">Dedup key: <code>{{ $event->dedup_key }}</code></p>
@endsection
