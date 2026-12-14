@if ($action)
    <form method="POST" action="{{ route('admin.orders.dtdc.approve', $order->id) }}" class="w-100">
        @csrf
        <div class="row g-2">
            @foreach (['total_weight' => 'Weight (g)', 'box_length' => 'Length (cm)', 'box_breadth' => 'Width (cm)', 'box_height' => 'Height (cm)'] as $field => $label)
                <div class="col-6 col-md-3">
                    <label for="dtdc-{{ $field }}" class="form-label">{{ $label }}</label>
                    <input id="dtdc-{{ $field }}" name="{{ $field }}" type="number"
                        value="{{ $order->{$field} > 0 ? $order->{$field} : '' }}"
                        class="form-control form-control-sm" min="0.01" max="99999999.99" step="0.01" required>
                </div>
            @endforeach
        </div>
        <button type="submit" class="btn btn-primary btn-sm mt-2">
            {{ $action === 'retry' ? 'Retry DTDC Booking' : 'Approve & Book DTDC' }}
        </button>
    </form>
@elseif ($order->dtdcShipment?->status === 'pending')
    <span class="badge bg-info">DTDC booking queued</span>
@elseif ($order->dtdcShipment?->status === 'submitting')
    <span class="badge bg-warning text-dark">DTDC confirmation pending</span>
@endif

@if (in_array($order->dtdcShipment?->status, ['rejected', 'submitting'], true) && $order->dtdcShipment->failure_reason)
    <div class="small text-danger text-wrap">{{ $order->dtdcShipment->failure_reason }}</div>
    <div class="small text-muted">
        Destination PIN {{ $order->pincode ?: 'missing' }} · {{ $order->dtdcShipment->is_cod ? 'COD' : 'Prepaid' }}
    </div>
@endif

@if ($isDtdc && filled($order->awb_code))
    <a href="#" class="btn btn-soft-primary btn-sm open-remote-modal"
        data-href="{{ route('admin.orders.dtdc.tracking', $order->id) }}" data-target="#xxlRemoteModal"
        data-load-error="Could not open DTDC tracking. Refresh Orders and try again.">
        Track DTDC {{ $order->awb_code }}
    </a>
    @if ($order->status !== 'cancelled')
        <a href="{{ route('admin.orders.dtdc.label', $order->id) }}" class="btn btn-soft-primary btn-sm">
            Download DTDC label
        </a>
    @endif
@endif
