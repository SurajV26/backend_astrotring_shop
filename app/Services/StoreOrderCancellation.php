<?php

namespace App\Services;

use App\Models\EmployeeCommission;
use App\Models\Order;
use App\Models\OrderItemCancellation;
use App\Models\Product;
use App\Models\StoreWallet;
use App\Models\StoreWalletTransaction;

class StoreOrderCancellation
{
    public function __construct(private DtdcShipping $shipping)
    {
    }

    public function isShipped(Order $order): bool
    {
        return in_array('shipped', [$order->status, $order->shipping_status], true);
    }

    public function canCancel(Order $order, bool $allowShippedExternal = false): bool
    {
        $closed = ['cancelled', 'delivered', 'rto'];
        if (in_array($order->status, $closed, true) || in_array($order->shipping_status, $closed, true)) {
            return false;
        }

        if (!$this->isShipped($order)) {
            return true;
        }

        if (!$allowShippedExternal || blank($order->courier_name) || $this->shipping->isDtdc($order)) {
            return false;
        }

        $shipment = $order->dtdcShipment;

        return blank($shipment?->awb) && !in_array($shipment?->status, ['pending', 'submitting', 'booked'], true);
    }

    // The caller locks the order and runs this operation in a transaction.
    public function cancel(
        Order $order,
        string $reason,
        ?bool $requestedCod = null,
        bool $allowShippedExternal = false,
    ): ?array {
        if ($order->status === 'cancelled') {
            throw new OrderCancellationException('Order already cancelled', OrderCancellationException::STATUS_CONFLICT);
        }
        if (!$this->canCancel($order, $allowShippedExternal)) {
            throw new OrderCancellationException('Order cannot be cancelled now', OrderCancellationException::STATUS_CONFLICT);
        }

        $order->loadMissing(['payment', 'items']);
        $isCod = $order->payment?->payment_mode === 'cod' || (float) $order->remaining_cod_amount > 0;
        $isPrepaid = !$isCod && ($order->payment
            ? $order->payment->payment_status === 'success'
            : filled($order->paid_at));
        if (($requestedCod === true && !$isCod) || ($requestedCod === false && !$isPrepaid)) {
            throw new OrderCancellationException('Use the cancellation endpoint for this order payment mode.');
        }

        // Shipped items only go back into inventory after the parcel comes back.
        if (!$this->isShipped($order)) {
            $this->restoreStock($order);
        }
        $cancelledAt = now();
        $refund = $isPrepaid ? $this->refundToWallet($order, $reason, $cancelledAt) : null;
        $order->payment?->update(['payment_status' => $isPrepaid ? 'refunded' : 'cancelled']);
        EmployeeCommission::where('order_id', $order->id)->update(['status' => 'cancelled']);
        $order->update([
            'status' => 'cancelled',
            'shipping_status' => 'cancelled',
            'cancelled_at' => $cancelledAt,
            'cancel_reason' => $reason,
            'rto_at' => null,
        ]);
        $this->shipping->cancel($order, $requestedCod);

        return $refund;
    }

    private function restoreStock(Order $order): void
    {
        $quantities = $order->items->groupBy('product_id')->map(fn ($items) => (int) $items->sum('quantity'));
        $products = Product::whereIn('id', $quantities->keys())->orderBy('id')->lockForUpdate()->get();
        foreach ($products as $product) {
            $stock = $product->stock_qty + $quantities[$product->id];
            $product->update([
                'stock_qty' => $stock,
                'stock_status' => $stock <= 0 ? 'out_of_stock' : ($stock <= 5 ? 'few_left' : 'in_stock'),
            ]);
        }
    }

    private function refundToWallet(Order $order, string $reason, $cancelledAt): array
    {
        $amount = round((float) $order->total_amount, 2);
        $wallet = StoreWallet::where('user_id', $order->user_id)->lockForUpdate()->firstOrCreate(
            ['user_id' => $order->user_id],
            ['balance' => 0, 'total_added' => 0, 'total_spent' => 0, 'total_refunded' => 0]
        );
        $before = $wallet->balance;
        $after = $before + $amount;
        $wallet->update(['balance' => $after, 'total_refunded' => $wallet->total_refunded + $amount]);
        StoreWalletTransaction::create([
            'user_id' => $order->user_id,
            'order_id' => $order->id,
            'type' => 'credit',
            'amount' => $amount,
            'source' => 'order_cancel',
            'balance_before' => $before,
            'balance_after' => $after,
            'note' => 'Order cancelled refund',
        ]);
        $total = (float) $order->items->sum('total');
        foreach ($order->items as $item) {
            OrderItemCancellation::create([
                'order_id' => $order->id,
                'order_item_id' => $item->id,
                'user_id' => $order->user_id,
                'quantity' => $item->quantity,
                'refund_amount' => $total > 0 ? round($item->total / $total * $amount, 2) : 0,
                'cancelled_at' => $cancelledAt,
                'reason' => $reason,
            ]);
        }

        return ['amount' => $amount, 'wallet_before' => $before, 'wallet_after' => $after];
    }
}
