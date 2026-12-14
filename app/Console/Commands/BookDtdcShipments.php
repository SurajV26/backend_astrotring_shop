<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Services\DtdcException;
use App\Services\DtdcShipping;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BookDtdcShipments extends Command
{
    protected $signature = 'dtdc:book
        {--order= : Local order ID for inspection or reconciliation}
        {--retry-rejected : Submit an explicitly rejected booking after correcting its details}
        {--confirm-unbooked : Resolve an unconfirmed booking after verifying DTDC did not create it}
        {--awb= : Register the AWB after verifying the shipment in DTDC}';

    protected $description = 'Book eligible store shipments or reconcile an existing DTDC consignment';

    public function handle(DtdcShipping $shipping): int
    {
        $orderId = $this->option('order');
        $awb = $this->option('awb');
        $retry = $this->option('retry-rejected');
        $unbooked = $this->option('confirm-unbooked');
        $actions = count(array_filter([$awb, $retry, $unbooked]));
        if ($actions > 1 || ($actions === 1 && !$orderId)) {
            $this->error('Provide --order with exactly one reconciliation action.');
            return self::FAILURE;
        }
        if ($orderId) {
            $order = Order::findOrFail($orderId);
            try {
                if ($awb) {
                    $shipping->registerAwb($order->id, $awb);
                } elseif ($unbooked) {
                    $shipping->confirmUnbooked($order->id);
                } elseif ($retry) {
                    $shipping->bookPending($order->id, true);
                }
            } catch (DtdcException $exception) {
                $this->error($exception->getMessage());
                return self::FAILURE;
            }
            $shipment = $shipping->shipment($order);
            $this->info('Order '.$order->order_number.' · '.($shipment?->status ?? 'manual').' · AWB '.($order->fresh()->awb_code ?? 'pending'));
            if ($shipment?->failure_reason) {
                $this->warn($shipment->failure_reason);
            }
            return self::SUCCESS;
        }
        $limit = max(1, min(500, (int) config('dtdc.booking_batch_size', 50)));
        $deadline = hrtime(true) + 40_000_000_000;
        $pendingIds = DB::table('dtdc_shipments')->where('status', 'pending')->orderBy('order_id')->limit($limit)->pluck('order_id');
        $result = self::SUCCESS;
        foreach ($pendingIds as $id) {
            if (hrtime(true) >= $deadline) {
                break;
            }
            try {
                $shipping->bookPending($id);
            } catch (DtdcException $exception) {
                $this->error('Order '.$id.' · '.$exception->getMessage());
                $result = self::FAILURE;
            } catch (\Throwable $exception) {
                report($exception);
                $this->error('Could not process DTDC booking for order '.$id.'.');
                $result = self::FAILURE;
            }
        }

        return $result;
    }
}
