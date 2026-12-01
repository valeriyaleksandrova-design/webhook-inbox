@if ($events->isEmpty())
    <p class="muted">No events yet.</p>
@else
    <table>
        <tr>
            <th>#</th>
            @if ($showEndpoint ?? false)<th>Endpoint</th>@endif
            <th>Received</th><th>Event</th><th>Dedup by</th><th>Duplicates</th><th>Attempts</th><th>Status</th>
        </tr>
        @foreach ($events as $event)
            <tr>
                <td><a href="{{ route('events.show', $event) }}">{{ $event->id }}</a></td>
                @if ($showEndpoint ?? false)<td>{{ $event->endpoint->name }}</td>@endif
                <td class="muted">{{ $event->created_at->diffForHumans() }}</td>
                <td><code>{{ data_get($event->payload, 'event_type') ?? data_get($event->payload, 'type') ?? '—' }}</code></td>
                <td class="muted">{{ $event->dedup_source }}</td>
                <td>{{ $event->duplicate_count ?: '' }}</td>
                <td>{{ $event->attempts ?: '' }}</td>
                <td>@include('inbox._status', ['status' => $event->status])</td>
            </tr>
        @endforeach
    </table>
@endif
