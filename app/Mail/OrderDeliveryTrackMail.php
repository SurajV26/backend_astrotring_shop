<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class OrderDeliveryTrackMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Order $order)
    {
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Your Astrotring order #'.$this->order->order_number.' has shipped',
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        $courier = trim((string) $this->order->courier_name);
        $storefrontUrl = trim((string) config('mail.storefront_url')) ?: 'https://astrotring.shop';
        $latestScan = strcasecmp($courier, 'DTDC') === 0 && filled($this->order->awb_code)
            ? DB::table('dtdc_tracking_events')
                ->where('order_id', $this->order->id)
                ->where('awb', $this->order->awb_code)
                ->orderByDesc('occurred_at')
                ->orderByDesc('id')
                ->first(['description', 'location', 'occurred_at'])
            : null;

        return new Content(
            view: 'emails.order_delivery_track',
            with: [
                'trackingUrl' => rtrim($storefrontUrl, '/').'/track-order/'.$this->order->id,
                'courier' => $courier,
                'latestScan' => $latestScan,
                'scanTime' => $latestScan?->occurred_at
                    ? Carbon::parse($latestScan->occurred_at, 'Asia/Kolkata')->format('d M Y, g:i A').' IST'
                    : null,
                'invoiceAttached' => $this->invoicePath() !== null,
            ],
        );
    }

    /**
     * Get the attachments for the message.
     *
     * @return array<int, \Illuminate\Mail\Mailables\Attachment>
     */
    public function attachments(): array
    {
        if ($path = $this->invoicePath()) {
            return [
                Attachment::fromPath($path)
                    ->as('Invoice.pdf')
                    ->withMime('application/pdf'),
            ];
        }

        return [];
    }

    private function invoicePath(): ?string
    {
        $path = $this->order->pdf ? storage_path('app/public/'.$this->order->pdf) : null;

        return $path && is_file($path) ? $path : null;
    }
}
