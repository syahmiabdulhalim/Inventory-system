<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Notification as Notifier;

/** An in-app alert for the bell: a title, one sentence, where to go, and how urgent it is. */
class Alert extends Notification
{
    public const LEVELS = ['info', 'warning', 'critical'];

    public function __construct(public string $title, public string $body, public string $url, public string $level = 'warning') {}

    /** Sends to everyone whose user type has this permission, like "purchase_orders.manage". */
    public static function toPermission(string $permission, string $title, string $body, string $url, string $level = 'warning'): void
    {
        Notifier::send(User::permission($permission)->active()->get(), new self($title, $body, $url, $level));
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['title' => $this->title, 'body' => $this->body, 'url' => $this->url, 'level' => $this->level];
    }
}
