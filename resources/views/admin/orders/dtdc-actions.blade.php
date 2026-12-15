@if ($bookingStatus === 'pending')
    <p class="alert alert-info py-2 mb-3" role="status">DTDC booking queued.</p>
@elseif ($bookingStatus === 'submitting' || ($bookingStatus === 'rejected' && filled($order->dtdcShipment->failure_reason)))
    <div class="alert alert-{{ $bookingStatus === 'rejected' ? 'danger' : 'warning' }} py-2 mb-3" role="alert">
        <strong>{{ $bookingStatus === 'rejected' ? 'DTDC booking rejected' : 'DTDC confirmation pending' }}</strong>
        @if ($order->dtdcShipment->failure_reason)
            <div class="text-break">{{ $order->dtdcShipment->failure_reason }}</div>
        @endif
        @if ($bookingStatus === 'rejected')
            <div class="small mt-1">Destination PIN {{ $order->pincode ?: 'missing' }} · {{ $order->dtdcShipment->is_cod ? 'COD' : 'Prepaid' }}</div>
        @endif
    </div>
@endif

@if ($isDtdc && filled($order->awb_code))
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('admin.orders.dtdc.tracking', $order->id) }}" class="btn btn-outline-primary btn-sm open-remote-modal"
            data-href="{{ route('admin.orders.dtdc.tracking', $order->id) }}" data-target="#xxlRemoteModal"
            data-load-error="Could not open DTDC tracking. Refresh Orders and try again.">Track DTDC</a>
        @if ($order->status !== 'cancelled')
            <a href="{{ route('admin.orders.dtdc.label', $order->id) }}" class="btn btn-outline-primary btn-sm">Download DTDC label</a>
        @endif
    </div>
@endif
