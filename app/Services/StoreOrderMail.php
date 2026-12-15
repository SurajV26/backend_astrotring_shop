<?php

namespace App\Services;

use App\Mail\AdminStoreOrderMail;
use App\Mail\OrderCancelledMail;
use App\Mail\OrderDeliveryTrackMail;
use App\Mail\OrderDetailsMail;
use App\Mail\OrderDeliveredMail;
use App\Mail\OrderThankYouMail;
use App\Models\Order;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

class StoreOrderMail
{
    public function placed(Order $order): void
    {
        $recipient = $this->customerEmail($order);
        $this->notify($recipient, new OrderThankYouMail($order));
        $this->notify($recipient, new OrderDetailsMail($order));
        $this->notify(config('mail.order_confirmation_bcc'), new AdminStoreOrderMail($order, false));
    }

    public function cancelled(Order $order): void
    {
        $this->notify($this->customerEmail($order), new OrderCancelledMail($order));

        if (filled($order->courier_name)
            && (filled($order->awb_code) || !app(DtdcShipping::class)->isDtdc($order))) {
            $this->notify(config('mail.order_confirmation_bcc'), new AdminStoreOrderMail($order, true));
        }
    }

    public function delivered(Order $order): void
    {
        if (!$order->delivered_at) {
            $order->updateQuietly(['delivered_at' => now()]);
        }
        $this->notify($this->customerEmail($order), new OrderDeliveredMail($order));
    }

    public function tracking(int $orderId): string
    {
        return DB::transaction(function () use ($orderId) {
            $order = Order::with('user')->lockForUpdate()->findOrFail($orderId);
            if ($order->tracking_email_sent_at) {
                return 'already_sent';
            }
            $statuses = [$order->status, $order->shipping_status];
            if (!in_array('shipped', $statuses, true)
                || array_intersect($statuses, ['cancelled', 'rto', 'delivered'])
                || blank($order->awb_code)) {
                return 'not_ready';
            }

            $recipient = $this->customerEmail($order);
            if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
                return 'missing_email';
            }

            Mail::to($recipient)->send(new OrderDeliveryTrackMail($order));
            $order->forceFill(['tracking_email_sent_at' => now()])->saveQuietly();

            return 'sent';
        });
    }

    private function customerEmail(Order $order): ?string
    {
        return $order->email ?: $order->user?->email;
    }

    private function notify(?string $recipient, Mailable $message): void
    {
        if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        try {
            Mail::to($recipient)->send($message);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
