<div id="order-view-wrapper" class="order-detail">
    @php
        $statusLabels = [
            'pending' => 'Pending', 'paid' => 'Paid', 'packed' => 'Packed', 'shipped' => 'Shipped',
            'delivered' => 'Delivered', 'rto' => 'RTO', 'cancelled' => 'Cancelled',
        ];
        $statusColors = [
            'pending' => 'warning text-dark', 'paid' => 'info text-dark', 'packed' => 'primary',
            'shipped' => 'dark', 'delivered' => 'success', 'rto' => 'dark', 'cancelled' => 'danger',
        ];
        $bookingStatus = $order->dtdcShipment?->status;
        $payment = $order->payment;
        $user = $order->user;
        $money = static fn ($value) => '₹' . number_format($value ?? 0, 2);
        $destination = collect([$order->city, $order->state, $order->country, $order->pincode])->filter()->implode(', ');
        $hasBookingChoice = $dtdcAction || $canBookExternally;
        $canEditAwb = !$hasBookingChoice && !$isDtdc && !in_array($bookingStatus, ['pending', 'submitting'], true)
            && !in_array($order->status, ['cancelled', 'delivered', 'rto'], true);
        $detailTabs = ['overview' => 'Overview', 'items' => 'Items', 'shipment' => 'Shipment', 'payment' => 'Payment & invoice'];
        $dates = collect([
            'Placed' => $order->created_at, 'Paid' => $order->paid_at, 'Delivered' => $order->delivered_at,
            'Cancelled' => $order->cancelled_at, 'Returned to origin' => $order->rto_at,
        ])->filter();
    @endphp

    <style>
        :is(#xlRemoteModal, #xxlRemoteModal) .modal-content:has(> .order-detail) {
            border: 0;
            border-radius: 16px;
            box-shadow: 0 16px 40px rgba(0, 0, 0, .18);
            overflow: hidden;
        }
        .order-detail, .order-detail .order-section {
            background-color: var(--bs-card-bg, var(--bs-modal-bg, #fff));
        }
        .order-detail .order-header {
            border: 0;
        }
        .order-detail .order-header .btn-close {
            box-sizing: border-box;
            flex: 0 0 auto;
            width: 2rem;
            height: 2rem;
            margin: 0;
        }
        .order-detail .modal-body {
            border-top: 1px solid var(--bs-border-color, #e7eaf0);
        }
        .order-detail .order-heading {
            font-size: clamp(1.15rem, 2.2vw, 1.5rem);
            overflow-wrap: anywhere;
        }
        .order-detail .order-section {
            border: 1px solid var(--bs-border-color, #e7eaf0);
            border-radius: .75rem;
            overflow: hidden;
        }
        .modal-dialog.modal-xxl:has(.order-detail) {
            max-width: min(1100px, calc(100% - 1.25rem)) !important;
        }
        .order-detail .order-section-title { font-size: 1rem; }
        .order-detail .order-tabs {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: .25rem;
        }
        .order-detail .order-tabs .nav-link {
            color: var(--bs-body-color);
            white-space: nowrap;
        }
        @media (max-width: 575.98px) {
            .order-detail .order-tabs {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
        .order-detail .order-tabs .nav-link.active {
            color: var(--bs-primary, #556ee6);
            background-color: rgba(var(--bs-primary-rgb, 85, 110, 230), .12);
            font-weight: 600;
        }
        .order-detail .order-status-select { flex: 1 1 10rem; }
        .order-detail .order-inset {
            background-color: rgba(var(--bs-primary-rgb, 85, 110, 230), .06);
            border: 1px solid rgba(var(--bs-primary-rgb, 85, 110, 230), .17);
            border-radius: .6rem;
        }
        .order-detail .order-metadata dt { font-weight: 400; }
        .order-detail .order-metadata dd { font-weight: 600; overflow-wrap: anywhere; }
        .order-detail .order-items th { white-space: nowrap; font-weight: 600; }
        .order-detail .order-product { min-width: 11rem; max-width: 22rem; }
        .order-detail .order-thumbnail { width: 44px; height: 44px; object-fit: cover; flex: 0 0 44px; }
        .order-detail [hidden] { display: none !important; }
    </style>

    <div class="modal-header order-header p-3 p-md-4 align-items-start gap-3">
        <div class="flex-grow-1">
            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                <h2 class="modal-title order-heading mb-0">Order #{{ $order->order_number }}</h2>
                <span class="badge bg-{{ $statusColors[$order->status] ?? 'secondary' }}">
                    {{ $statusLabels[$order->status] ?? ucfirst($order->status ?? 'pending') }}
                </span>
            </div>
            <div class="small text-muted">{{ $user?->name ?: ($order->name ?: 'Customer') }}</div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
    </div>

    <div class="px-3 px-md-4 pb-3">
        <div class="nav nav-pills order-tabs" role="tablist" aria-label="Order details">
            @foreach ($detailTabs as $tab => $label)
                <button type="button" class="nav-link @if ($loop->first) active @endif"
                    id="order-tab-{{ $tab }}" data-bs-toggle="tab" data-bs-target="#order-panel-{{ $tab }}"
                    role="tab" aria-controls="order-panel-{{ $tab }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}">
                    {{ $label }}
                </button>
            @endforeach
        </div>
    </div>

    <div class="modal-body bg-light p-3 p-md-4">
        <div class="tab-content">
            @foreach (array_keys($detailTabs) as $tab)
                <div class="tab-pane @if ($loop->first) active @endif" id="order-panel-{{ $tab }}"
                    role="tabpanel" aria-labelledby="order-tab-{{ $tab }}" tabindex="0">
                    @include('admin.orders.detail.' . $tab)
                </div>
            @endforeach
        </div>
    </div>

    <script>
        (() => {
            const wrapper = document.getElementById('order-view-wrapper');
            const bookingMethod = wrapper.querySelector('#order-booking-method');
            const status = wrapper.querySelector('#order-status');

            bookingMethod?.addEventListener('change', () => {
                wrapper.querySelectorAll('[data-booking-panel]').forEach(panel => {
                    panel.hidden = panel.dataset.bookingPanel !== bookingMethod.value;
                });
            });

            status?.addEventListener('change', () => {
                const cancelling = status.value === 'cancelled';
                const reason = wrapper.querySelector('[data-cancel-reason]');
                const notice = wrapper.querySelector('[data-cancel-notice]');

                reason.hidden = !cancelling;
                reason.querySelector('input').required = cancelling;
                if (notice) notice.hidden = !cancelling;
            });
        })();
    </script>
</div>
