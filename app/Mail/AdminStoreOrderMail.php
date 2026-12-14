<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AdminStoreOrderMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Order $order, public bool $cancelled)
    {
    }

    public function envelope(): Envelope
    {
        $subject = $this->cancelled ? 'Booked order cancelled' : 'New order received';

        return new Envelope(subject: $subject.' #'.$this->order->order_number.' | Astrotring');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.admin_store_order');
    }
}
