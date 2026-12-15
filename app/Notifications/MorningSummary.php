<?php

namespace App\Notifications;

use App\Support\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The 7 am email to admins and managers. $summary comes from App\Services\Purchasing\MorningReport. */
class MorningSummary extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public array $summary) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $s = $this->summary;
        $n = fn ($count, $word) => number_format($count).' '.str($word)->plural($count);
        $mail = (new MailMessage)->subject('SmartBox morning summary, '.$s['date'])
            ->greeting('Good morning')
            ->line('**Yesterday:** '.$n($s['units'], 'unit').' sold, '.Settings::money($s['sales']).' in sales.');

        foreach ($s['branches'] as $branch) {
            $mail->line("{$branch['name']}: ".$n($branch['units'], 'unit').', '.Settings::money($branch['sales']).
                ", {$branch['reorder']} to reorder, {$branch['out']} out of stock.");
        }

        $mail->line('**Waiting for you:** '.$n($s['drafts'], 'draft order').' to check and send, '.$n($s['counts'], 'stock take').' still open.');

        if ($s['moves'] ?? 0) {
            $mail->line('**Move before you buy:** '.$n($s['moves'], 'product').' can come from another branch that has spare (Purchase orders).');
        }

        if ($s['dead']['products'] ?? 0) {
            $mail->line('**Not selling:** '.$n($s['dead']['products'], 'product').' ('.$n($s['dead']['units'], 'unit').") with no sale in {$s['dead']['days']} days. See Reports, Not selling.");
        }

        if ($s['late']) {
            $mail->line('**Late deliveries:**');
            foreach ($s['late'] as $order) {
                $mail->line("{$order['number']} from {$order['supplier']} to {$order['branch']}, due {$order['due']} (".$n($order['days'], 'day').' late).');
            }
        }

        return $mail->action('Open SmartBox', route('dashboard'))
            ->line('Turn this email off in Settings, Alerts.');
    }
}
