<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class StorefrontPasswordResetMail extends Mailable
{
    public function __construct(public string $link) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Reset your storefront password');
    }

    public function content(): Content
    {
        return new Content(text: 'shop.password-reset-message');
    }
}
