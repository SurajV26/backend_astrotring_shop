<div class="row g-3">
    <div class="col-lg-6">
        <section class="order-section p-3 p-md-4" aria-labelledby="order-payment-title">
            <h3 class="order-section-title mb-3" id="order-payment-title">Payment record</h3>
            @if ($payment)
                <dl class="order-metadata row g-3 mb-0">
                    <div class="col-6">
                        <dt class="small text-muted">Method</dt>
                        <dd class="mb-0">{{ strtoupper($payment->payment_mode ?: '—') }}</dd>
                    </div>
                    <div class="col-6">
                        <dt class="small text-muted">Gateway</dt>
                        <dd class="mb-0">{{ strtoupper($payment->payment_gateway ?: '—') }}</dd>
                    </div>
                    <div class="col-6">
                        <dt class="small text-muted">Recorded payment</dt>
                        <dd class="mb-0">{{ $money($payment->amount) }} · {{ ucfirst($payment->payment_status ?? 'Recorded') }}</dd>
                    </div>
                    @if (filled($payment->transaction_id))
                        <div class="col-6">
                            <dt class="small text-muted">Transaction ID</dt>
                            <dd class="mb-0">{{ $payment->transaction_id }}</dd>
                        </div>
                    @endif
                </dl>
            @else
                <p class="text-muted mb-0">No separate payment record for this order.</p>
            @endif
        </section>
    </div>
    <div class="col-lg-6">
        <section class="order-section p-3 p-md-4" aria-labelledby="order-invoice-title">
            <h3 class="order-section-title mb-3" id="order-invoice-title">Order totals & invoice</h3>
            @php
                $amounts = [
                    'Subtotal' => $money($order->subtotal),
                    'Discount' => '−' . $money($order->discount),
                    'Delivery charge' => $money($order->delivery_charge),
                ];
                if (isset($order->price_breakdown['cod_charge'])) {
                    $amounts['COD charge'] = $money($order->price_breakdown['cod_charge']);
                }
                $amounts['Wallet used'] = $money($order->wallet_used);
                $amounts['Amount paid'] = $money($order->paid_amount);
                if ($order->is_cod_advance) {
                    $amounts['COD advance paid'] = $money($order->advance_paid_amount);
                }
            @endphp
            <dl class="mb-3">
                @if ($order->coupon)
                    <div class="d-flex justify-content-between gap-2 mb-2">
                        <dt class="fw-normal text-muted">Coupon</dt>
                        <dd class="mb-0 fw-semibold">{{ $order->coupon->code }}</dd>
                    </div>
                @endif
                @foreach ($amounts as $label => $value)
                    <div class="d-flex justify-content-between gap-2 mb-2">
                        <dt class="fw-normal text-muted">{{ $label }}</dt>
                        <dd class="mb-0">{{ $value }}</dd>
                    </div>
                @endforeach
                <div class="d-flex justify-content-between gap-2 pt-2 border-top fw-bold">
                    <dt>Order total</dt>
                    <dd class="mb-0">{{ $money($order->total_amount) }}</dd>
                </div>
                @if ($order->is_cod_advance)
                    <div class="d-flex justify-content-between gap-2 mt-2">
                        <dt class="fw-normal text-muted">Due on delivery</dt>
                        <dd class="mb-0">{{ $money($order->remaining_cod_amount) }}</dd>
                    </div>
                @endif
            </dl>

            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('admin.orders.invoice.view', $order->id) }}" target="_blank" rel="noopener"
                    class="btn btn-outline-primary btn-sm">View invoice</a>
                <a href="{{ route('admin.orders.invoice.download', $order->id) }}"
                    class="btn btn-outline-primary btn-sm">Download PDF</a>
            </div>
        </section>
    </div>
</div>
