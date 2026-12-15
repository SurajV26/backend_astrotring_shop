<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Order;
use App\Services\ShipwayService;
use Illuminate\Support\Facades\DB;

class SyncShipwayOrders extends Command
{
    protected $signature = 'sync:shipway';
    protected $description = 'Sync Shipway Orders';

    public function handle()
    {
        $awaitingSync = Order::whereNull('awb_code')
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')->from('dtdc_shipments')
                    ->whereColumn('dtdc_shipments.order_id', 'orders.id');
            })
            ->whereIn('shipping_status', ['pending','created']);

        foreach ((clone $awaitingSync)->limit(20)->get() as $order) {

            $response = ShipwayService::getOrderDetails($order);

            if (!$response) continue;

            // 👇 response structure adjust karna pad sakta hai
            $data = $response['data'] ?? null;

            if (!$data) continue;

            DB::transaction(function () use ($awaitingSync, $order, $data) {
                // Recheck after the network request in case an admin booked the order meanwhile.
                $current = (clone $awaitingSync)->whereKey($order->id)->lockForUpdate()->first();
                $current?->update([
                    'awb_code' => $data['awb_code'] ?? $current->awb_code,
                    'shipment_id' => $data['shipment_id'] ?? $current->shipment_id,
                    'courier_name' => $data['courier_name'] ?? $current->courier_name,
                    'shipping_status' => $data['status'] ?? $current->shipping_status,
                ]);
            });
        }

        $this->info('Shipway sync done');

        return 0;
    }
}
