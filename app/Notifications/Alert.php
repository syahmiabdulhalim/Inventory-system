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

    /** Sends to everyone with one of these roles. */
    public static function toRoles(array $roles, string $title, string $body, string $url, string $level = 'warning'): void
    {
        Notifier::send(User::role($roles)->get(), new self($title, $body, $url, $level));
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
