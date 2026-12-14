<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use DateTimeImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DtdcTrackingWebhookController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $token = (string) config('dtdc.webhook_token');
        abort_if($token === '', 503, 'DTDC tracking webhook is disabled.');
        abort_unless(hash_equals($token, (string) $request->bearerToken()), 401);

        $data = $request->validate([
            'shipment.strShipmentNo' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9]+$/D'],
            'shipment.strCNTypeCode' => ['required', 'string', 'max:32'],
            'shipmentStatus' => ['required', 'array', 'max:100'],
            'shipmentStatus.*.strAction' => ['required', 'string', 'max:32'],
            'shipmentStatus.*.strActionDesc' => ['required', 'string', 'max:255'],
            'shipmentStatus.*.strOrigin' => ['nullable', 'string', 'max:255'],
            'shipmentStatus.*.strActionDate' => ['required', 'string', 'date_format:dmY'],
            'shipmentStatus.*.strActionTime' => ['required', 'string', 'date_format:Hi,His'],
        ]);
        abort_unless($data['shipment']['strCNTypeCode'] === config('dtdc.customer_code'), 403);

        $awb = $data['shipment']['strShipmentNo'];
        DB::transaction(function () use ($awb, $data) {
            $shipment = DB::table('dtdc_shipments')->where('awb', $awb)->first();
            if (!$shipment) {
                return;
            }
            $order = Order::query()->whereKey($shipment->order_id)->where('awb_code', $awb)
                ->where('courier_name', 'DTDC')->lockForUpdate()->first();
            if (!$order || $order->status === 'cancelled') {
                return;
            }

            $events = [];
            foreach ($data['shipmentStatus'] as $scan) {
                $time = str_pad($scan['strActionTime'], 6, '0');
                $occurredAt = DateTimeImmutable::createFromFormat('!dmY His', $scan['strActionDate'].' '.$time)
                    ->format('Y-m-d H:i:s');
                $location = $scan['strOrigin'] ?? null;
                $code = $scan['strAction'];
                $events[] = [
                    'order_id' => $order->id,
                    'awb' => $awb,
                    'event_key' => hash('sha256', json_encode([$order->id, $awb, $occurredAt, $code, $location], JSON_THROW_ON_ERROR)),
                    'scan_code' => $code,
                    'description' => $scan['strActionDesc'],
                    'location' => $location,
                    'occurred_at' => $occurredAt,
                ];
            }
            DB::table('dtdc_tracking_events')->insertOrIgnore($events);

            if ($order->status === 'packed' && in_array('PCUP', array_column($events, 'scan_code'), true)) {
                $order->update(['status' => 'shipped', 'shipping_status' => 'shipped']);
            }
        });

        return response()->json(['status' => true]);
    }
}
