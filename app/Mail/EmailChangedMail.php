<?php

namespace App\Mail;

use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Sent to the OLD address after the account email changes; $user->email is already the new one. */
class EmailChangedMail extends PasswordChangedMail
{
    public function envelope(): Envelope
    {
        return new Envelope(subject: 'The email on your Peyton Ghalib account was changed');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.email-changed');
    }
}
