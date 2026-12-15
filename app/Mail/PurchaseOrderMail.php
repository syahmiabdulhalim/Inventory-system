<?php

namespace App\Mail;

use App\Models\Purchasing\PurchaseOrder;
use App\Models\User;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The order's PDF to the supplier, or ($late) a question about when it comes. Replies go to the person who sent it. */
class PurchaseOrderMail extends Mailable
{
    public function __construct(public PurchaseOrder $order, public User $sender, public bool $late = false) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->late
                ? 'When will purchase order '.$this->order->number().' arrive?'
                : 'Purchase order '.$this->order->number().' from '.config('app.name'),
            replyTo: [new Address($this->sender->email, $this->sender->name)],
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.purchase-order');
    }

    public function attachments(): array
    {
        return [Attachment::fromData(fn () => $this->order->pdf()->output(), $this->order->number().'.pdf')->withMime('application/pdf')];
    }
}
