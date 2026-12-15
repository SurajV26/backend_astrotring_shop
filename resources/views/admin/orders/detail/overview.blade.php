<div class="row g-3">
    <div class="col-lg-6">
        <section class="order-section h-100 p-3 p-md-4" aria-labelledby="order-recipient-title">
            <h3 class="order-section-title mb-3" id="order-recipient-title">Delivery address</h3>
            <address class="mb-3 text-break">
                <strong class="d-block">{{ $order->name ?: ($user?->name ?? 'Recipient') }}</strong>
                <span class="d-block">{{ $order->address ?: 'No street address saved' }}</span>
                @if ($destination)
                    <span class="d-block">{{ $destination }}</span>
                @endif
            </address>
            <dl class="order-metadata row g-2 mb-0">
                <div class="col-sm-6">
                    <dt class="small text-muted">Delivery phone</dt>
                    <dd class="mb-0">{{ collect([$order->mobile, $order->alternative_mobile])->filter()->implode(' / ') ?: '—' }}</dd>
                </div>
                <div class="col-sm-6">
                    <dt class="small text-muted">Order email</dt>
                    <dd class="mb-0">{{ $order->email ?: ($user?->email ?? '—') }}</dd>
                </div>
                @if ($user)
                    <div class="col-12">
                        <dt class="small text-muted">Customer account</dt>
                        <dd class="mb-0">
                            {{ collect([$user->name, $user->code, $user->mobile])->filter()->implode(' · ') ?: '—' }}
                        </dd>
                    </div>
                @endif
            </dl>
        </section>
    </div>
    <div class="col-lg-6">
        <section class="order-section h-100 p-3 p-md-4" aria-labelledby="order-status-title">
            <h3 class="order-section-title mb-3" id="order-status-title">Order activity</h3>
            <dl class="order-metadata row g-3 mb-0">
                @foreach ($dates as $label => $date)
                    <div class="col-sm-6">
                        <dt class="small text-muted">{{ $label }}</dt>
                        <dd class="mb-0">{{ $date->format('d M Y, g:i A') }}</dd>
                    </div>
                @endforeach
            </dl>

            @if ($order->status === 'cancelled')
                <div class="alert alert-danger mt-3 mb-0">
                    <div class="fw-semibold">Cancellation reason</div>
                    <div class="text-break">{{ $order->cancel_reason ?: 'No reason recorded.' }}</div>
                </div>
            @else
                <form method="POST" action="{{ route('admin.orders.update-status', $order->id) }}" class="border-top pt-3 mt-3">
                    @csrf
                    @method('PUT')
                    @php
                        $beforeShipping = ['pending', 'paid', 'packed'];
                        $currentStatus = $isShipped && in_array($order->status, $beforeShipping, true) ? 'shipped' : $order->status;
                    @endphp
                    <div class="d-flex flex-wrap align-items-end gap-2">
                        <div class="order-status-select">
                            <label for="order-status" class="form-label small">Order status</label>
                            <select id="order-status" name="status" class="form-select" required>
                                @foreach ($statusLabels as $status => $label)
                                    @continue($status === 'delivered' && $order->status !== 'delivered')
                                    @continue($status === 'cancelled' && !$canCancelOrder)
                                    @continue($isShipped && in_array($status, $beforeShipping, true))
                                    <option value="{{ $status }}" @selected($currentStatus === $status)
                                        @disabled($status === 'delivered')>
                                        {{ $status === 'rto' ? 'Returned to origin (RTO)' : $label }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="order-status-select" data-cancel-reason hidden>
                            <label for="order-cancel-reason" class="form-label small">Cancellation reason</label>
                            <input type="text" id="order-cancel-reason" name="cancel_reason"
                                class="form-control" maxlength="1000">
                        </div>
                        <button type="submit" class="btn btn-outline-primary">Update status</button>
                    </div>
                    @if (filled($order->courier_name) && !$isDtdc)
                        <p class="small text-muted mt-2 mb-0" data-cancel-notice hidden>
                            Cancel the shipment with the external courier separately.
                            @if ($isShipped)
                                Restock the items after the parcel returns.
                            @endif
                        </p>
                    @endif
                </form>
            @endif
        </section>
    </div>
</div>
