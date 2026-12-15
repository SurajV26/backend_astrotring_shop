<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use App\Models\User;
use App\Models\Cart;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Coupon;
use App\Models\Category;
use App\Models\Product;
use App\Services\DtdcClient;
use App\Services\DtdcException;
use App\Services\DtdcShipping;
use App\Services\OrderCancellationException;
use App\Services\StoreOrderCancellation;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use App\Services\OrderPdfService;
use App\Services\StoreOrderMail;
use App\Exports\OrdersExport;
use Maatwebsite\Excel\Facades\Excel;

class OrderController extends Controller
{
    public function getIndex()
    {
        return view('admin.orders.index');
    }

    public function getList(Request $request)
    {
        $orders = Order::with(['user', 'coupon', 'items.product.category'])
            ->when($request->user_id, function ($q) use ($request) {
                $q->where('user_id', $request->user_id);
            })
            ->when($request->category_id, function ($q) use ($request) {
                $q->whereHas('items.product', function ($p) use ($request) {
                    $p->where('category_id', $request->category_id);
                });
            })
            ->when($request->product_id, function ($q) use ($request) {
                $q->whereHas('items', function ($i) use ($request) {
                    $i->where('product_id', $request->product_id);
                });
            })
            ->when($request->status, function ($q) use ($request) {
                $q->where('status', $request->status);
            })
            ->when(auth()->user()->type == 'employee', function ($q) {
                $q->whereHas('coupon', function ($coupon) {
                    $coupon->where('employee_id', auth()->id());
                });
            })
            ->latest();

        return datatables()->of($orders)
            ->addColumn('order_no', function ($o) {
                return \Illuminate\Support\Str::limit($o->order_number, 20);
            })

            ->addColumn('user', function ($o) {
                $code = \Illuminate\Support\Str::limit($o->user->code, 10);
                $name = \Illuminate\Support\Str::limit($o->user->name, 10);
        
                return '[ <b>'.$code.'</b> ]<br>'.$name;
            })
            
            ->addColumn('category', function ($o) {
            
                return $o->items
                    ->pluck('product.category.name')
                    ->unique()
                    ->map(function ($name) {
                        return \Illuminate\Support\Str::limit($name, 10);
                    })
                    ->implode(', ');
            })
            
            ->addColumn('products', function ($order) {
                return $order->items->map(function ($item) {
                    $name = \Illuminate\Support\Str::limit($item->product_name, 10);
                    return '<div class="mb-1">'.$name.'</div>';
                })->implode('');
            })
            ->addColumn('items_count', function ($order) {
                return '<span class="fw-bold">'.$order->items->count().'</span>';
            })
            ->addColumn('amount', fn ($o) => '₹ '.number_format($o->total_amount, 2))
            ->addColumn('status', function ($o) {
                return match ($o->status) {
                    'pending'   => '<span class="badge bg-warning">Pending</span>',
                    'paid'      => '<span class="badge bg-info">Paid</span>',
                    'packed'    => '<span class="badge bg-primary">Packed</span>',
                    'shipped'   => '<span class="badge bg-dark">Shipped</span>',
                    'delivered' => '<span class="badge bg-success">Delivered</span>',
                    'cancelled' => '<span class="badge bg-danger">Cancelled</span>'
                        .(filled($o->cancel_reason) ? '<div class="small text-wrap">'.e($o->cancel_reason).'</div>' : ''),
                    'rto'       => '<span class="badge bg-dark text-warning">RTO</span>',
                    default     => $o->status
                };
            })
            ->addColumn('created_at', fn ($o) =>
                $o->created_at->format('d M Y h:i A')
            )
            ->rawColumns(['user', 'products', 'status'])
            ->make(true);
    }

    public function approveDtdc(Request $request, int $id, DtdcShipping $shipping)
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        $parcel = $request->validate([
            'total_weight' => ['sometimes', 'required', 'numeric', 'min:0.01', 'max:99999999.99', 'decimal:0,2'],
            'box_length' => ['sometimes', 'required', 'numeric', 'min:0.01', 'max:99999999.99', 'decimal:0,2'],
            'box_breadth' => ['sometimes', 'required', 'numeric', 'min:0.01', 'max:99999999.99', 'decimal:0,2'],
            'box_height' => ['sometimes', 'required', 'numeric', 'min:0.01', 'max:99999999.99', 'decimal:0,2'],
        ]);
        try {
            $shipping->approveBooking($id, $parcel);
        } catch (DtdcException $exception) {
            return back()->with('dtdc_error', $exception->getMessage());
        }

        $shipment = Order::findOrFail($id)->dtdcShipment;
        return match ($shipment?->status) {
            'booked' => back()->with('dtdc_success', 'Order marked Packed. DTDC AWB '.$shipment->awb),
            'pending' => back()->with('dtdc_success', 'DTDC booking is queued. Refresh the Orders list to check its status.'),
            'submitting' => back()->with('dtdc_error', $shipment->failure_reason
                ?? 'DTDC booking confirmation is pending. Check the order reference in DTDC before retrying.'),
            default => back()->with('dtdc_error', $shipment?->failure_reason ?? 'The order could not be booked with DTDC.'),
        };
    }

    public function trackDtdc(Request $request, int $id, DtdcShipping $shipping)
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        $order = Order::findOrFail($id);
        abort_unless($shipping->isDtdc($order) && filled($order->awb_code), 404);

        $tracking = null;
        $error = null;
        if ($order->status !== 'cancelled') {
            try {
                $tracking = $shipping->tracking($order);
            } catch (DtdcException $exception) {
                $error = $exception->getMessage();
            } catch (ConnectionException) {
                $error = 'Could not connect to DTDC tracking. Try again shortly.';
            }
        }

        return view('admin.orders.dtdc-tracking', compact('order', 'tracking', 'error'));
    }

    public function approveExternal(Request $request, int $id, DtdcShipping $shipping)
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        $booking = $request->validate([
            'courier_name' => ['nullable', 'string', 'max:255', 'not_regex:/^DTDC$/i'],
            'awb_code' => ['nullable', 'string', 'max:255'],
        ], [
            'courier_name.not_regex' => 'Choose DTDC in the booking dropdown to use the DTDC integration.',
        ]);

        try {
            $shipping->bookExternally($id, $booking['courier_name'] ?? null, $booking['awb_code'] ?? null);
        } catch (DtdcException $exception) {
            return back()->withErrors(['booking' => $exception->getMessage()]);
        }

        return back()->with('success', 'External booking recorded. Order marked Packed.');
    }

    public function downloadDtdcLabel(Request $request, int $id, DtdcShipping $shipping, DtdcClient $client)
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        $order = Order::findOrFail($id);
        abort_unless($order->status !== 'cancelled' && $shipping->isDtdc($order)
            && preg_match('/^[A-Za-z0-9]{1,64}$/D', (string) $order->awb_code), 404);

        try {
            $pdf = $client->shippingLabel($order->awb_code);
        } catch (DtdcException $exception) {
            return redirect()->route('admin.orders.index')->with('dtdc_error', $exception->getMessage());
        } catch (ConnectionException) {
            return redirect()->route('admin.orders.index')->with('dtdc_error', 'Could not connect to DTDC to download the label. Try again shortly.');
        }

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="DTDC-'.$order->awb_code.'.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function export(Request $request)
    {
        $request->validate([
            'from_date' => [
                'required',
                'date_format:Y-m-d',
            ],

            'to_date' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:from_date',
            ],

            'status' => [
                'nullable',
                'in:pending,paid,packed,shipped,delivered,rto,cancelled',
            ],

            'user_id' => [
                'nullable',
                'integer',
                'exists:users,id',
            ],

            'category_id' => [
                'nullable',
                'integer',
                'exists:categories,id',
            ],

            'product_id' => [
                'nullable',
                'integer',
                'exists:products,id',
            ],
        ]);

        $fileName = 'orders_' .
            $request->from_date .
            '_to_' .
            $request->to_date .
            '.xlsx';

        return Excel::download(
            new OrdersExport(
                $request->from_date,
                $request->to_date,
                $request->status,
                $request->user_id,
                $request->category_id,
                $request->product_id,
                auth()->user()
            ),
            $fileName
        );
    }

    public function getView(Request $request, $id, DtdcShipping $shipping, StoreOrderCancellation $cancellation)
    {
        $order = Order::with([
            'user',
            'payment',
            'coupon',
            'addressData',
            'items',
            'items.product' => function ($q) {
                $q->withTrashed();
            },
            'items.product.images',
            'items.product.category',
            'items.product.storeReviews' => function ($q) {
                $q->select('id','product_id','user_id','rating','review');
            }
        ])->findOrFail($id);

        if (
            auth()->user()->type == 'employee' &&
            (
                !$order->coupon ||
                $order->coupon->employee_id != auth()->id()
            )
        ) {
            abort(403);
        }

        $canManageBooking = $request->user()->isSuperAdmin();
        $isDtdc = $shipping->isDtdc($order);
        $externalBookingIssue = $canManageBooking ? $shipping->externalBookingIssue($order) : null;
        $dtdcBookingIssue = match (true) {
            !in_array(strtolower(trim((string) $order->country)), ['in', 'india'], true) => 'This DTDC service only ships within India.',
            !preg_match('/^\d{6}$/D', (string) $order->pincode) => 'DTDC requires a six-digit destination PIN.',
            default => null,
        };
        $dtdcAction = $canManageBooking && !$dtdcBookingIssue ? $shipping->approvalAction($order) : null;
        $canBookExternally = $canManageBooking && $externalBookingIssue === null;
        $canCancelOrder = $this->canCancelOrders($request->user()) && $cancellation->canCancel($order, allowShippedExternal: true);
        $isShipped = $cancellation->isShipped($order);

        return view('admin.orders.view', compact(
            'order', 'canManageBooking', 'isDtdc', 'externalBookingIssue', 'dtdcBookingIssue', 'dtdcAction', 'canBookExternally',
            'canCancelOrder', 'isShipped',
        ));
    }
    
    public function updateStatus(Request $request, $id, StoreOrderCancellation $cancellation, DtdcShipping $shipping)
    {
        $request->validate([
            'status' => 'required|in:pending,paid,packed,shipped,rto,cancelled',
            'cancel_reason' => 'required_if:status,cancelled|nullable|string|max:1000',
        ]);

        $order = Order::with('coupon')->findOrFail($id);

        // Employee permission check
        if (
            auth()->user()->type == 'employee' &&
            (
                !$order->coupon ||
                $order->coupon->employee_id != auth()->id()
            )
        ) {
            abort(403);
        }

        $status = $request->status;
        abort_if($status === 'cancelled' && !$this->canCancelOrders($request->user()), 403);

        try {
            DB::transaction(function () use ($order, $status, $request, $cancellation, $shipping) {
                $order = Order::query()->lockForUpdate()->findOrFail($order->id);
                if ($status === 'cancelled') {
                    if ($order->status !== 'cancelled') {
                        $cancellation->cancel($order, trim($request->cancel_reason), allowShippedExternal: true);
                    }
                    return;
                }
                if ($order->status === 'cancelled') {
                    throw new OrderCancellationException('A cancelled order cannot be reopened.');
                }
                if ($cancellation->isShipped($order) && in_array($status, ['pending', 'paid', 'packed'], true)) {
                    throw new OrderCancellationException('This order has already shipped and cannot return to a pre-shipping status.');
                }
                if (in_array($status, ['packed', 'shipped'], true) && blank($order->awb_code)
                    && (blank($order->courier_name) || $shipping->isDtdc($order))
                    && ($order->dtdcShipment || $shipping->approvalAction($order))) {
                    throw new DtdcException('Complete shipment booking before marking the order packed or shipped.');
                }
                $order->update([
                    'status' => $status,
                    'shipping_status' => $status,
                    'rto_at' => $status === 'rto' ? ($order->rto_at ?? now()) : null,
                    'cancelled_at' => null,
                    'cancel_reason' => null,
                ]);
            });
        } catch (DtdcException | OrderCancellationException $exception) {
            return back()->withErrors(['status' => $exception->getMessage()]);
        }

        return back()->with(
            'success',
            'Order status updated successfully.'
        );
    }

    private function canCancelOrders(User $user): bool
    {
        return $user->isSuperAdmin() && (int) $user->role_id === 1;
    }

    public function viewPdf(int $id, OrderPdfService $pdfService)
    {
        $order = Order::findOrFail($id);
        $this->authorizeOrderAccess($order);

        return $pdfService->download($order, inline: true);
    }

    public function downloadPdf(int $id, OrderPdfService $pdfService)
    {
        $order = Order::findOrFail($id);
        $this->authorizeOrderAccess($order);

        return $pdfService->download($order);
    }

    private function authorizeOrderAccess(Order $order): void
    {
        if (
            auth()->user()->type === 'employee' &&
            (
                !$order->coupon ||
                $order->coupon->employee_id != auth()->id()
            )
        ) {
            abort(403);
        }
    }

    public function sendMail(Request $request, $id, StoreOrderMail $mail)
    {
        $request->validate([
            'awb_code' => 'required|string|max:255'
        ]);

        try {
            $order = DB::transaction(function () use ($request, $id) {
                $order = Order::with('user')->lockForUpdate()->findOrFail($id);
                $this->authorizeOrderAccess($order);
                $shipping = app(DtdcShipping::class);
                $awb = trim($request->awb_code);
                if (in_array($shipping->shipment($order)?->status, ['pending', 'submitting'], true)
                    || ($shipping->isDtdc($order) && $awb !== $order->awb_code)) {
                    throw new DtdcException('Complete the DTDC booking before changing its AWB.');
                }
                $order->update(['awb_code' => $awb]);

                return $order;
            });
        } catch (DtdcException $exception) {
            return back()->withErrors(['awb_code' => $exception->getMessage()]);
        }

        try {
            $result = $mail->tracking($order->id);
        } catch (\Symfony\Component\Mailer\Exception\TransportExceptionInterface $exception) {
            report($exception);

            return back()->withErrors(['email' => 'The mail server could not send the tracking email. Try again shortly.']);
        }

        return match ($result) {
            'sent' => back()->with('success', 'Tracking email sent.'),
            'already_sent' => back()->with('success', 'Tracking email was already sent for this order.'),
            'missing_email' => back()->withErrors(['email' => 'This order has no valid customer email address.']),
            default => back()->with('success', 'AWB saved. The tracking email is sent after the order ships.'),
        };
    }
}
