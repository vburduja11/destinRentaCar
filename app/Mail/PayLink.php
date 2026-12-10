<?php

namespace App\Mail;

use App\Domain\Settings\BusinessIdentity;
use App\Models\Reservation;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** "Send pay link": the booking's payment page (72 hours). Plain for now; Phase 13 gives every email its Figma design. */
class PayLink extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Reservation $reservation, public string $url, public int $amountCents) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Pay for booking '.$this->reservation->number);
    }

    public function content(): Content
    {
        return new Content(
            html: 'mail.manage.pay-link',
            text: 'mail.manage.pay-link-text',
            with: ['business' => app(BusinessIdentity::class)],
        );
    }
}
