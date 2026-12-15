<section class="order-section" aria-labelledby="order-items-title">
    <div class="p-3 p-md-4 pb-md-3 d-flex flex-wrap justify-content-between gap-2 align-items-baseline">
        <h3 class="order-section-title mb-0" id="order-items-title">Items</h3>
        <span class="small text-muted">{{ $order->items->count() }} product lines · {{ $order->items->sum('quantity') }} units</span>
    </div>
    <div class="table-responsive">
        <table class="order-items table align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th scope="col" class="ps-3 ps-md-4">Product</th>
                    <th scope="col">Stock</th>
                    <th scope="col" class="text-end">Qty</th>
                    <th scope="col" class="text-end">Unit price</th>
                    <th scope="col" class="text-end">Line total</th>
                    <th scope="col">Parcel specs</th>
                    <th scope="col" class="pe-3 pe-md-4">Review</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($order->items as $item)
                    @php
                        $product = $item->product;
                        $review = $product?->storeReviews->firstWhere('user_id', $order->user_id);
                        $productName = $item->product_name ?: ($product?->name ?? 'Deleted product');
                    @endphp
                    <tr>
                        <td class="ps-3 ps-md-4">
                            <div class="d-flex align-items-center gap-2 order-product">
                                @if ($item->product_image)
                                    <img src="{{ asset('storage/product/' . $item->product_image) }}"
                                        class="order-thumbnail rounded border" alt="" loading="lazy">
                                @endif
                                <div>
                                    <div class="fw-semibold">{{ $productName }}</div>
                                    <div class="small text-muted">
                                        {{ collect([$product?->code, $product?->category?->name, $item->ratti ? $item->ratti . ' ratti' : null])->filter()->implode(' · ') }}
                                    </div>
                                </div>
                            </div>
                        </td>
                        <td>{{ $product?->stock_qty ?? '—' }}</td>
                        <td class="text-end">{{ $item->quantity }}</td>
                        <td class="text-end text-nowrap">{{ $money($item->price) }}</td>
                        <td class="text-end text-nowrap fw-semibold">{{ $money($item->total) }}</td>
                        <td class="small text-nowrap">
                            {{ $item->weight ?? '—' }} g<br>
                            {{ $item->length ?? '—' }} × {{ $item->breadth ?? '—' }} × {{ $item->height ?? '—' }} cm
                        </td>
                        <td class="pe-3 pe-md-4 small">
                            @if ($review)
                                <span class="fw-semibold">{{ $review->rating }}/5</span>
                                @if ($review->review)
                                    <div class="text-muted text-break">{{ $review->review }}</div>
                                @endif
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-4">No items found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
