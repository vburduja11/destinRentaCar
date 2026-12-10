<?php

namespace App\Mail;

use App\Domain\Settings\BusinessIdentity;
use App\Models\Reservation;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Manage My Booking: the 6-digit code (15 minutes). */
class ManageBookingCode extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Reservation $reservation, public string $code) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->code.' is your code for booking '.$this->reservation->number);
    }

    public function content(): Content
    {
        return new Content(
            html: 'mail.manage.code',
            text: 'mail.manage.code-text',
            with: ['business' => app(BusinessIdentity::class)],
        );
    }
}
