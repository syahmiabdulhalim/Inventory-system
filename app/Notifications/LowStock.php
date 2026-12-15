<?php

namespace App\Notifications;

use App\Models\Stock\Stock;
use App\Support\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sent to admins, managers and that branch's staff when a product reaches its reorder point: bell and email. */
class LowStock extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Stock $stock)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return Settings::get('alerts.email_low_stock') ? ['database', 'mail'] : ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $stock = $this->stock->fresh(['product', 'branch']);
        $out = $stock->quantity === 0;

        return [
            'title' => ($out ? 'Out of stock: ' : 'Reorder: ').$stock->product->name,
            'body' => ($out ? 'None left' : "Down to {$stock->quantity}")." at {$stock->branch->name}. The reorder point is {$stock->low_stock_threshold}.",
            'url' => route('products.show', $stock->product),
            'level' => $out ? 'critical' : 'warning',
        ];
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
