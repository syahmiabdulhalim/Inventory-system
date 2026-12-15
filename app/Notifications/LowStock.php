<?php

namespace App\Notifications;

use App\Models\Stock\Stock;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Emailed to admins and managers when a product reaches its reorder point at a branch. */
class LowStock extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Stock $stock)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $stock = $this->stock->fresh(['product', 'branch']);
        $what = $stock->quantity === 0 ? 'is out of stock' : "is down to {$stock->quantity}";

        return (new MailMessage)
            ->subject("Reorder: {$stock->product->name} at {$stock->branch->name}")
            ->line("{$stock->product->name} ({$stock->product->sku}) {$what} at {$stock->branch->name}.")
            ->line("The reorder point is {$stock->low_stock_threshold}.")
            ->action('Open the product', route('products.show', $stock->product));
    }
}
