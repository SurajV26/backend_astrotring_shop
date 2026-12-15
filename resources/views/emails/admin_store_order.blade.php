<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $cancelled ? 'Booked order cancelled' : 'New order received' }}</title>
</head>
@php
    $accent = $cancelled ? '#c62828' : '#e65100';
    $gradientEnd = $cancelled ? '#ef5350' : '#fb8c00';
    $panel = $cancelled ? '#fff5f5' : '#fff8f0';
@endphp
<body style="margin:0;background:#fff3e0;color:#292524;font-family:Arial,sans-serif;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
        <tr>
            <td align="center" style="padding:24px 12px;">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0"
                       style="max-width:600px;background:#fff;border-radius:14px;overflow:hidden;">
                    <tr>
                        <td align="center" style="padding:22px;background-color:{{ $accent }};background-image:linear-gradient(135deg,{{ $accent }},{{ $gradientEnd }});color:#fff;">
                            <p style="margin:0;font-size:24px;font-weight:bold;">Astrotring</p>
                            <p style="margin:5px 0 0;font-size:13px;">Spiritual &amp; Gemstone Store</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:24px;">
                            <h1 style="margin:0 0 8px;color:{{ $accent }};font-size:24px;">
                                {{ $cancelled ? 'Booked order cancelled' : 'New order received' }}
                            </h1>
                            <p style="margin:0 0 20px;color:#57534e;font-size:14px;"><strong>Order #{{ $order->order_number }}</strong></p>

                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0"
                                   style="background:{{ $panel }};border-radius:10px;font-size:14px;">
                                <tr>
                                    <td style="padding:12px 14px 6px;">Customer</td>
                                    <td align="right" style="padding:12px 14px 6px;"><strong>{{ $order->name ?: ($order->user?->name ?: 'Customer') }}</strong></td>
                                </tr>
                                <tr>
                                    <td style="padding:6px 14px;">Payment</td>
                                    <td align="right" style="padding:6px 14px;"><strong>{{ strtoupper($order->payment?->payment_mode ?: 'Prepaid') }}</strong></td>
                                </tr>
                                <tr>
                                    <td style="padding:6px 14px 12px;">Order total</td>
                                    <td align="right" style="padding:6px 14px 12px;color:{{ $accent }};font-size:16px;"><strong>₹{{ number_format($order->total_amount, 2) }}</strong></td>
                                </tr>
                            </table>

                            @if ($cancelled)
                                <div style="margin:18px 0 0;padding:14px;border:1px solid #ffcdd2;border-radius:10px;background:{{ $panel }};font-size:14px;line-height:1.5;">
                                    <p style="margin:0 0 6px;">
                                        <strong>Courier:</strong> {{ $order->courier_name }}
                                        @if (filled($order->awb_code))
                                            &nbsp; <strong>AWB:</strong> {{ $order->awb_code }}
                                        @endif
                                    </p>
                                    @if ($order->cancelled_at)
                                        <p style="margin:0 0 6px;"><strong>Cancelled on:</strong> {{ $order->cancelled_at->copy()->timezone('Asia/Kolkata')->format('d M Y, g:i A') }} IST</p>
                                    @endif
                                    <p style="margin:0;"><strong style="color:{{ $accent }};">Cancellation reason:</strong> {{ $order->cancel_reason ?: 'No reason recorded' }}</p>
                                </div>
                            @endif

                            <h2 style="margin:22px 0 8px;font-size:16px;">{{ $cancelled ? 'Cancelled items' : 'Order items' }}</h2>
                            <table width="100%" cellspacing="0" cellpadding="0" style="font-size:14px;">
                                @foreach ($order->items as $item)
                                    <tr>
                                        <td style="padding:10px 0;border-bottom:1px solid #f1e5db;overflow-wrap:anywhere;">{{ $item->product_name }}</td>
                                        <td align="right" style="padding:10px 0 10px 12px;border-bottom:1px solid #f1e5db;white-space:nowrap;">Qty: {{ $item->quantity }}</td>
                                    </tr>
                                @endforeach
                            </table>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
