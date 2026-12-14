<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Your order has shipped</title>
</head>
<body style="margin:0;background:#fff3e0;color:#292524;font-family:Arial,sans-serif;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
        <tr>
            <td align="center" style="padding:24px 12px;">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0"
                       style="max-width:600px;background:#fff;border-radius:14px;overflow:hidden;">
                    <tr>
                        <td align="center" style="padding:22px;background-color:#e65100;background-image:linear-gradient(135deg,#e65100,#fb8c00);color:#fff;">
                            <p style="margin:0;font-size:24px;font-weight:bold;">Astrotring</p>
                            <p style="margin:5px 0 0;font-size:13px;">Spiritual &amp; Gemstone Store</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:24px;">
                            <h1 style="margin:0 0 8px;color:#e65100;font-size:24px;">Your order has shipped</h1>
                            <p style="margin:0 0 20px;color:#57534e;font-size:14px;line-height:1.6;">
                                Hi {{ $order->name ?: ($order->user?->name ?: 'there') }}, your order <strong>#{{ $order->order_number }}</strong> is on its way.
                            </p>

                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0"
                                   style="background:#fff8f0;border-radius:10px;font-size:14px;">
                                @if (filled($courier))
                                    <tr>
                                        <td style="padding:12px 14px 6px;">Courier</td>
                                        <td align="right" style="padding:12px 14px 6px;"><strong>{{ $courier }}</strong></td>
                                    </tr>
                                @endif
                                <tr>
                                    <td style="padding:10px 14px;">Tracking number (AWB)</td>
                                    <td align="right" style="padding:10px 14px;color:#9a3412;overflow-wrap:anywhere;"><strong>{{ $order->awb_code }}</strong></td>
                                </tr>
                                @if ($latestScan)
                                    <tr>
                                        <td colspan="2" style="padding:12px 14px;border-top:1px solid #ffe0b2;line-height:1.5;">
                                            <p style="margin:0 0 5px;font-size:12px;color:#57534e;">Last courier scan at the time of this email</p>
                                            <p style="margin:0 0 4px;"><strong>{{ $latestScan->description }}</strong></p>
                                            @if ($latestScan->location)
                                                <p style="margin:0 0 4px;">{{ $latestScan->location }}</p>
                                            @endif
                                            @if ($scanTime)
                                                <p style="margin:0;color:#57534e;">{{ $scanTime }}</p>
                                            @endif
                                        </td>
                                    </tr>
                                @endif
                            </table>

                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
                                <tr>
                                    <td align="center" style="padding:22px 0 0;">
                                        <a href="{{ $trackingUrl }}"
                                           style="display:inline-block;padding:13px 25px;background-color:#c2410c;color:#fff;text-decoration:none;border-radius:7px;font-size:15px;font-weight:bold;">
                                            Track Order
                                        </a>
                                        <p style="margin:12px 0 0;color:#57534e;font-size:13px;line-height:1.6;">
                                            Open this link any time to see your latest delivery status, location and scan times on Astrotring.
                                        </p>
                                    </td>
                                </tr>
                            </table>

                            <h2 style="margin:22px 0 8px;font-size:16px;">Order items</h2>
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="font-size:14px;">
                                @foreach ($order->items as $item)
                                    <tr>
                                        <td style="padding:10px 0;border-bottom:1px solid #f1e5db;overflow-wrap:anywhere;">{{ $item->product_name }}</td>
                                        <td align="right" style="padding:10px 0 10px 12px;border-bottom:1px solid #f1e5db;white-space:nowrap;">Qty: {{ $item->quantity }}</td>
                                    </tr>
                                @endforeach
                            </table>

                            @if ($invoiceAttached)
                                <p style="margin:16px 0 0;color:#57534e;font-size:13px;">Your invoice is attached.</p>
                            @endif
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
