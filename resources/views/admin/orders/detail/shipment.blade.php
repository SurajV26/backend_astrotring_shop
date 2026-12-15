<section class="order-section p-3 p-md-4" aria-labelledby="order-fulfillment-title">
    <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
        <h3 class="order-section-title mb-0" id="order-fulfillment-title">Shipment</h3>
        <span class="badge bg-{{ $statusColors[$order->shipping_status] ?? 'secondary' }}">
            {{ $statusLabels[$order->shipping_status] ?? ucfirst($order->shipping_status ?? 'pending') }}
        </span>
    </div>

    @if (filled($order->courier_name) || filled($order->awb_code) || filled($order->shipment_id))
        <dl class="order-metadata row g-2 mb-3">
            <div class="col-6 col-lg-4">
                <dt class="small text-muted">Courier</dt>
                <dd class="mb-0">{{ $order->courier_name ?: '—' }}</dd>
            </div>
            <div class="col-6 col-lg-4">
                <dt class="small text-muted">Tracking number</dt>
                <dd class="mb-0">{{ $order->awb_code ?: 'Awaiting entry' }}</dd>
            </div>
            @if (filled($order->shipment_id))
                <div class="col-6 col-lg-4">
                    <dt class="small text-muted">Shipment reference</dt>
                    <dd class="mb-0">{{ $order->shipment_id }}</dd>
                </div>
            @endif
        </dl>
    @endif

    @if ($canManageBooking)
        @include('admin.orders.dtdc-actions')
    @endif

    @if ($hasBookingChoice)
        <div class="order-inset p-3">
            <label for="order-booking-method" class="form-label fw-semibold">Booking method</label>
            <select id="order-booking-method" class="form-select mb-3">
                <option value="dtdc" @selected($dtdcAction) @disabled(!$dtdcAction)>DTDC</option>
                <option value="external" @selected(!$dtdcAction) @disabled(!$canBookExternally)>Book another way</option>
            </select>

            @if ($dtdcAction)
                <div data-booking-panel="dtdc">
                    <p class="small text-muted mb-3">Enter the packed parcel’s measurements. The order becomes Packed when DTDC assigns its tracking number.</p>
                    <form method="POST" action="{{ route('admin.orders.dtdc.approve', $order->id) }}">
                        @csrf
                        <div class="row g-2">
                            @foreach (['total_weight' => 'Weight (g)', 'box_length' => 'Length (cm)', 'box_breadth' => 'Width (cm)', 'box_height' => 'Height (cm)'] as $field => $label)
                                <div class="col-6 col-md-3">
                                    <label for="dtdc-{{ $field }}" class="form-label small">{{ $label }}</label>
                                    <input id="dtdc-{{ $field }}" name="{{ $field }}" type="number"
                                        value="{{ $order->{$field} > 0 ? $order->{$field} : '' }}"
                                        class="form-control" min="0.01" max="99999999.99" step="0.01" required>
                                </div>
                            @endforeach
                        </div>
                        <button type="submit" class="btn btn-primary mt-3">
                            {{ $dtdcAction === 'retry' ? 'Retry DTDC booking' : 'Approve & book DTDC' }}
                        </button>
                    </form>
                </div>
            @endif

            @if ($canBookExternally)
                <div data-booking-panel="external" @if ($dtdcAction) hidden @endif>
                    <p class="small text-muted mb-3">Book with your chosen carrier, then record the shipment here to mark the order Packed. You can add the tracking number later.</p>
                    @if (!$dtdcAction && $dtdcBookingIssue && $bookingStatus !== 'pending')
                        <p class="small text-muted mb-3">{{ $dtdcBookingIssue }}</p>
                    @endif
                    @if ($bookingStatus === 'pending')
                        <p class="small text-muted mb-3">Recording an external shipment removes this order from the DTDC queue.</p>
                    @endif
                    <form method="POST" action="{{ route('admin.orders.external.approve', $order->id) }}">
                        @csrf
                        <div class="row g-2">
                            <div class="col-md-6">
                                <label class="form-label small" for="external-courier">Courier name <span class="text-muted">(optional)</span></label>
                                <input class="form-control" id="external-courier" name="courier_name" maxlength="255">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small" for="external-awb">Tracking number <span class="text-muted">(optional)</span></label>
                                <input class="form-control" id="external-awb" name="awb_code" maxlength="255">
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary mt-3">Record external booking</button>
                    </form>
                </div>
            @endif
        </div>
    @elseif ($canManageBooking && blank($order->courier_name) && blank($order->awb_code)
        && in_array($order->status, ['pending', 'paid', 'packed'], true) && $externalBookingIssue)
        <p class="small text-muted mb-0">{{ $externalBookingIssue }}</p>
    @elseif (blank($order->courier_name) && blank($order->awb_code) && !$bookingStatus)
        <p class="small text-muted mb-0">No shipment recorded.</p>
    @endif

    @if ($canEditAwb || ($canManageBooking && $isDtdc && filled($order->awb_code) && $order->status === 'shipped'))
        <form method="POST" action="{{ route('admin.orders.send-mail', $order->id) }}" class="mt-3">
            @csrf
            @if ($isDtdc)
                <input type="hidden" name="awb_code" value="{{ $order->awb_code }}">
                <button type="submit" class="btn btn-outline-primary btn-sm">Send tracking email</button>
            @else
                <label for="order-awb" class="form-label small">Tracking number</label>
                <div class="d-flex flex-wrap gap-2">
                    <input id="order-awb" name="awb_code" class="form-control form-control-sm w-auto mw-100"
                        value="{{ $order->awb_code }}" maxlength="255" required>
                    <button type="submit" class="btn btn-outline-primary btn-sm">Save tracking number</button>
                </div>
                <p class="small text-muted mb-0 mt-2">The tracking email is sent once the order is Shipped and a tracking number is available.</p>
            @endif
        </form>
    @endif
</section>
