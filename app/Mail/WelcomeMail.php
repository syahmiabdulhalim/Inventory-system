<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A new person's sign-in details, or a new temporary password for someone already here. */
class WelcomeMail extends Mailable
{
    public function __construct(public User $user, public string $password, public User $sender, public bool $again = false) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->again ? 'Your new temporary password for '.config('app.name') : 'Your '.config('app.name').' account');
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.welcome');
    }
}
