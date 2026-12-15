<?php

namespace App\Services;

use App\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class DtdcShipping
{
    public function __construct(private DtdcClient $client)
    {
    }

    // Called inside the checkout transaction, after all order items are saved.
    public function queueBooking(Order $order, bool $isCod): void
    {
        if (!config('dtdc.auto_book') || !$this->isApproved($order)) {
            return;
        }

        $this->insertPending($order, $isCod);
    }

    public function approvalAction(Order $order): ?string
    {
        if (!$this->canBook($order) || $this->paymentMode($order) === null || !$this->isApproved($order)) {
            return null;
        }

        return match ($order->dtdcShipment?->status) {
            null => 'approve',
            'rejected' => 'retry',
            default => null,
        };
    }

    public function externalBookingIssue(Order $order): ?string
    {
        $shipment = $order->dtdcShipment;
        if ($shipment?->status === 'submitting') {
            return 'Check whether DTDC created the shipment before booking another way.';
        }

        if (filled($shipment?->awb) || $shipment?->status === 'booked'
            || filled($order->awb_code) || filled($order->shipment_id) || filled($order->courier_name)) {
            return 'This order already has a shipment.';
        }

        if (!$this->canBook($order)
            || in_array($order->shipping_status, ['shipped', 'delivered', 'cancelled', 'rto'], true)) {
            return 'Only orders awaiting shipment can be booked.';
        }

        return $this->paymentMode($order) === null
            ? 'Confirm payment or COD before booking this order.'
            : null;
    }

    public function bookExternally(int $orderId, ?string $courier, ?string $awb): void
    {
        DB::transaction(function () use ($orderId, $courier, $awb) {
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);
            if ($issue = $this->externalBookingIssue($order)) {
                throw new DtdcException($issue);
            }

            if ($order->dtdcShipment) {
                $this->updateShipment($order, 'skipped');
            }

            $order->update([
                'courier_name' => $courier ?: 'External courier',
                'awb_code' => $awb,
                'status' => 'packed',
                'shipping_status' => 'packed',
            ]);
        });
    }

    public function approveBooking(int $orderId, array $parcel = []): void
    {
        $queued = DB::transaction(function () use ($orderId, $parcel) {
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);
            if (filled($order->courier_name) && !$this->isDtdc($order)) {
                throw new DtdcException('This order already has an external shipment.');
            }
            $action = $this->approvalAction($order);
            if (!$action) {
                if ($order->dtdcShipment || $this->isDtdc($order)) {
                    return false;
                }
                throw new DtdcException('This order is not eligible for DTDC booking. Check the order status, payment and product settings.');
            }
            $order->fill($parcel);
            if (min($order->total_weight, $order->box_length, $order->box_breadth, $order->box_height) <= 0) {
                throw new DtdcException('Enter the parcel weight and all three dimensions before booking with DTDC.');
            }
            if ($order->isDirty()) {
                $order->saveQuietly();
            }
            if ($action === 'approve') {
                $this->insertPending($order, $this->paymentMode($order) === 'cod');
            } else {
                $this->updateShipment($order, 'pending');
            }

            return true;
        });
        if ($queued) {
            $this->bookPending($orderId);
        }
    }

    public function bookPending(int $orderId, bool $retryRejected = false): void
    {
        $claim = DB::transaction(function () use ($orderId, $retryRejected) {
            $order = Order::query()->lockForUpdate()->find($orderId);
            $shipment = $order ? $this->shipment($order) : null;
            if (!$shipment || $shipment->status !== ($retryRejected ? 'rejected' : 'pending')) {
                return null;
            }
            if (!$this->canBook($order)) {
                $this->updateShipment($order, 'skipped');
                return null;
            }
            if (!$this->isApproved($order)) {
                $this->updateShipment($order, 'rejected', 'The order contains products outside the DTDC allowlist.');
                return null;
            }
            $this->updateShipment($order, 'submitting');
            DB::table('dtdc_shipments')->where('order_id', $order->id)->update(['submitted_at' => now()]);

            return [$order, (bool) $shipment->is_cod];
        });
        if (!$claim) {
            return;
        }

        [$order, $isCod] = $claim;
        try {
            $awb = $this->client->book($order, $isCod);
        } catch (DtdcException | ConnectionException $exception) {
            $rejected = $exception instanceof DtdcException && $exception->getCode() === DtdcException::BOOKING_REJECTED;
            $reason = $exception instanceof ConnectionException
                ? 'DTDC did not respond before the connection failed or timed out. Check the order reference in DTDC before retrying.'
                : $exception->getMessage();
            DB::table('dtdc_shipments')->where('order_id', $order->id)->where('status', 'submitting')->update([
                'status' => $rejected ? 'rejected' : 'submitting',
                'failure_reason' => $reason,
            ]);
            Log::warning('DTDC booking did not complete.', [
                'order_id' => $order->id,
                'reference' => $order->order_number,
                'status' => $rejected ? 'rejected' : 'submitting',
            ]);
            return;
        }

        $this->registerAwb($orderId, $awb);
    }

    // Also used by support after verifying an existing DTDC AWB against the order in DTDC.
    public function registerAwb(int $orderId, string $awb): void
    {
        if (!preg_match('/^[A-Za-z0-9]{1,64}$/D', $awb)) {
            throw new DtdcException('Invalid DTDC AWB.');
        }
        DB::transaction(function () use ($orderId, $awb) {
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);
            if ($order->status === 'cancelled'
                || (filled($order->courier_name) && !$this->isDtdc($order))
                || (filled($order->awb_code) && $order->awb_code !== $awb)) {
                throw new DtdcException('The order already has a different shipment or is cancelled.');
            }

            $shipment = $this->shipment($order);
            DB::table('dtdc_shipments')->updateOrInsert(['order_id' => $orderId], [
                'is_cod' => $shipment?->is_cod ?? ($order->payment?->payment_mode === 'cod' || (float) $order->remaining_cod_amount > 0),
                'status' => 'booked',
                'awb' => $awb,
                'failure_reason' => null,
            ]);
            $shouldPack = in_array($order->status, ['pending', 'paid', 'packed'], true)
                && !in_array($order->shipping_status, ['shipped', 'delivered', 'rto', 'cancelled'], true);
            $order->updateQuietly([
                'awb_code' => $awb,
                'courier_name' => 'DTDC',
                'status' => $shouldPack ? 'packed' : $order->status,
                'shipping_status' => $shouldPack ? 'packed' : $order->shipping_status,
            ]);
        });
    }

    public function confirmUnbooked(int $orderId): void
    {
        DB::transaction(function () use ($orderId) {
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);
            $shipment = $this->shipment($order);
            if ($shipment?->status !== 'submitting' || filled($order->awb_code)) {
                throw new DtdcException('This order has no unconfirmed DTDC booking.');
            }
            if ($shipment->submitted_at > now()->subMinute()->toDateTimeString()) {
                throw new DtdcException('The booking request may still be running. Check DTDC again after one minute.');
            }
            $this->updateShipment($order, 'rejected', 'Operator verified that DTDC did not book the consignment.');
        });
    }

    public function shipment(Order $order): ?object
    {
        return DB::table('dtdc_shipments')->where('order_id', $order->id)->first();
    }

    public function isDtdc(Order $order): bool
    {
        return strcasecmp(trim((string) $order->courier_name), 'DTDC') === 0;
    }

    public function tracking(Order $order): ?array
    {
        $events = DB::table('dtdc_tracking_events')
            ->where('order_id', $order->id)->where('awb', $order->awb_code)
            ->orderByDesc('occurred_at')->orderByDesc('id')->limit(100)->get()
            ->map(function ($scan) {
                $time = CarbonImmutable::parse($scan->occurred_at);
                return [
                    'status' => $scan->description,
                    'date' => $time->format('dmY'),
                    'time' => $time->format('His'),
                    'location' => $scan->location,
                ];
            });

        try {
            $carrier = $this->client->track($order->awb_code);
        } catch (DtdcException | ConnectionException $exception) {
            if ($events->isEmpty()) {
                throw $exception;
            }
            $carrier = null;
        }

        if ($events->isEmpty()) {
            return $carrier;
        }

        $events = $events->concat($carrier['events'] ?? [])
            ->unique(fn (array $event) => json_encode([
                substr($this->trackingTimestamp($event), 0, 12),
                strtolower(trim((string) $event['status'])),
                strtolower(trim((string) $event['location'])),
            ]))
            ->sortByDesc(fn (array $event) => $this->trackingTimestamp($event))
            ->values();
        $latest = $events->first();
        if (filled($carrier['status'] ?? null) && strcmp($this->trackingTimestamp($carrier), $this->trackingTimestamp($latest)) >= 0) {
            $latest = $carrier;
        }

        return [
            'status' => $latest['status'],
            'date' => $latest['date'],
            'time' => $latest['time'],
            'events' => $events->all(),
        ];
    }

    private function trackingTimestamp(array $event): string
    {
        $date = trim((string) ($event['date'] ?? ''));
        $time = trim((string) ($event['time'] ?? ''));
        if (!preg_match('/^\d{8}$/D', $date)) {
            return '';
        }

        $time = preg_match('/^(\d{4}|\d{6})$/D', $time) ? str_pad($time, 6, '0') : '000000';

        return substr($date, 4, 4).substr($date, 2, 2).substr($date, 0, 2).$time;
    }

    // The caller holds the order lock and commits local cancellation only after DTDC confirms it.
    public function cancel(Order $order, ?bool $isCod = null): void
    {
        $shipment = $this->shipment($order);
        if ($shipment && $isCod !== null && (bool) $shipment->is_cod !== $isCod) {
            throw new DtdcException('Use the cancellation endpoint for this order payment mode.');
        }
        if ($shipment?->status === 'submitting') {
            throw new DtdcException('DTDC booking confirmation is pending. Please contact support if it remains pending.');
        }
        if ($this->isDtdc($order) && filled($order->awb_code)) {
            try {
                $this->client->cancel($order->awb_code);
            } catch (ConnectionException) {
                throw new DtdcException('DTDC cancellation could not be confirmed.');
            }
        }
        if ($shipment) {
            $this->updateShipment($order, 'cancelled');
        }
    }

    private function isApproved(Order $order): bool
    {
        $ids = $order->relationLoaded('items') ? $order->items->pluck('product_id') : $order->items()->pluck('product_id');
        $selectedIds = (array) config('dtdc.approved_product_ids');

        return $ids->isNotEmpty() && ($selectedIds === [] || $ids->diff($selectedIds)->isEmpty());
    }

    private function canBook(Order $order): bool
    {
        return in_array($order->status, ['pending', 'paid', 'packed'], true)
            && blank($order->awb_code) && blank($order->shipment_id) && blank($order->courier_name);
    }

    private function paymentMode(Order $order): ?string
    {
        if ($order->payment?->payment_mode === 'cod' && (float) $order->remaining_cod_amount > 0) {
            return 'cod';
        }

        if ($order->paid_at && (blank($order->payment_id) || $order->payment?->payment_status === 'success')) {
            return 'prepaid';
        }

        return null;
    }

    private function insertPending(Order $order, bool $isCod): void
    {
        DB::table('dtdc_shipments')->insert([
            'order_id' => $order->id,
            'is_cod' => $isCod,
            'status' => 'pending',
        ]);
    }

    private function updateShipment(Order $order, string $status, ?string $reason = null): void
    {
        DB::table('dtdc_shipments')->where('order_id', $order->id)->update([
            'status' => $status,
            'failure_reason' => $reason,
        ]);
    }
}
