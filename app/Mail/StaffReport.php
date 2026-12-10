<?php

namespace App\Mail;

use App\Domain\Emails\EmailMessage;
use App\Domain\Settings\BusinessIdentity;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A staff report that belongs to no booking (the nightly Stripe reconcile), in the shared email layout. */
class StaffReport extends Mailable
{
    use Queueable;

    public function __construct(public EmailMessage $message) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->message->subject);
    }

    public function content(): Content
    {
        return new Content(html: 'mail.booking', text: 'mail.booking-text', with: [
            'm' => $this->message,
            'staff' => true,
            'business' => app(BusinessIdentity::class),
        ]);
    }
}
