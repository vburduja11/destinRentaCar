<?php

namespace App\Mail;

use App\Domain\Settings\BusinessIdentity;
use App\Models\Reservation;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Manage My Booking: the secure link (30 minutes). Plain for now; Phase 13 gives every email its Figma design. */
class ManageBookingLink extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Reservation $reservation, public string $url) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your link to booking '.$this->reservation->number);
    }

    public function content(): Content
    {
        return new Content(
            html: 'mail.manage.link',
            text: 'mail.manage.link-text',
            with: ['business' => app(BusinessIdentity::class)],
        );
    }
}
