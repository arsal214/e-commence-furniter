<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Sent when an account signs in from a browser/device it has not used before. */
class NewSignInMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public User $user, public string $device, public string $where, public string $when) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'New sign-in to your Peyton Ghalib account');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.new-sign-in');
    }
}
