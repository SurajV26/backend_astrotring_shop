<div class="modal-header">
    <h5 class="modal-title">DTDC tracking for {{ $order->order_number }}</h5>
    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
</div>

<div class="modal-body">
    <p class="mb-2"><strong>AWB</strong> {{ $order->awb_code }}</p>

    @if ($order->status === 'cancelled')
        <p class="mb-0">Shipment cancelled.</p>
    @elseif ($error)
        <p class="text-danger mb-0">{{ $error }}</p>
    @elseif (!$tracking)
        <p class="mb-0">DTDC tracking has no records for this AWB yet. Check again after DTDC records a scan.</p>
    @else
        <p><strong>Current status</strong> {{ $tracking['status'] ?? 'Awaiting an update' }}</p>
        @if ($tracking['events'])
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead>
                        <tr><th>Event</th><th>Date</th><th>Time</th><th>Location</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($tracking['events'] as $event)
                            <tr>
                                <td>{{ $event['status'] }}</td>
                                <td>{{ $event['date'] }}</td>
                                <td>{{ $event['time'] }}</td>
                                <td>{{ $event['location'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endif
</div>
