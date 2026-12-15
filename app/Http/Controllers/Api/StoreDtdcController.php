<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\DtdcClient;
use App\Services\DtdcException;
use App\Services\DtdcShipping;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;

class StoreDtdcController extends Controller
{
    public function serviceability(Request $request, DtdcClient $client)
    {
        $data = $request->validate(['pincode' => 'required|digits:6']);
        try {
            return response()->json(['status' => true, 'data' => $client->serviceability((string) $data['pincode'])]);
        } catch (DtdcException | ConnectionException) {
            return $this->unavailable('DTDC pincode lookup is temporarily unavailable.');
        }
    }

    public function tracking(Request $request, int $id, DtdcShipping $shipping)
    {
        $order = $this->ownedOrder($request, $id);
        $isDtdc = $shipping->isDtdc($order);
        $booking = $isDtdc || blank($order->courier_name) ? $shipping->shipment($order) : null;
        $data = [
            'order_id' => $order->id,
            'order_number' => $order->order_number,
            'shipping_status' => $order->shipping_status,
            'courier_name' => $order->courier_name ?? ($booking ? 'DTDC' : null),
            'awb_code' => $order->awb_code,
            'booking_status' => $booking?->status,
            'tracking' => null,
        ];
        if ($order->status !== 'cancelled' && $isDtdc && filled($order->awb_code)) {
            try {
                $data['tracking'] = $shipping->tracking($order);
            } catch (DtdcException | ConnectionException) {
                return $this->unavailable('DTDC tracking is temporarily unavailable.', $data);
            }
        }

        return response()->json(['status' => true, 'data' => $data]);
    }

    public function proofOfDelivery(Request $request, int $id, DtdcShipping $shipping, DtdcClient $client)
    {
        $order = $this->ownedOrder($request, $id);
        abort_unless($order->status !== 'cancelled' && $shipping->isDtdc($order) && filled($order->awb_code), 404);
        try {
            return response()->json(['status' => true, 'data' => $client->proofOfDelivery($order->awb_code)])
                ->header('Cache-Control', 'private, no-store');
        } catch (DtdcException | ConnectionException) {
            return $this->unavailable('DTDC proof of delivery is unavailable.');
        }
    }

    private function ownedOrder(Request $request, int $id): Order
    {
        return Order::where('user_id', $request->user()->id)->findOrFail($id);
    }

    private function unavailable(string $message, ?array $data = null)
    {
        return response()->json(['status' => false, 'message' => $message, 'data' => $data], 503);
    }
}
