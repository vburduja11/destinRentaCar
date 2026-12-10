<?php

namespace App\Mail;

use App\Domain\Emails\EmailKind;
use App\Domain\Emails\EmailMessage;
use App\Domain\Settings\BusinessIdentity;
use App\Models\Reservation;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Every booking email (renter and staff) in the one Figma layout, HTML plus a plain-text version. No tracking pixels. */
class BookingEmail extends Mailable
{
    use Queueable;

    /** @param list<array{name: string, bytes: string, mime: string}> $files */
    public function __construct(
        public EmailKind $kind,
        public ?Reservation $reservation,
        public EmailMessage $message,
        public array $files = [],
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->message->subject);
    }

    public function content(): Content
    {
        return new Content(html: 'mail.booking', text: 'mail.booking-text', with: [
            'm' => $this->message,
            'staff' => $this->kind->toStaff(),
            'business' => app(BusinessIdentity::class),
        ]);
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return array_map(fn (array $f) => Attachment::fromData(fn () => $f['bytes'], $f['name'])->withMime($f['mime']), $this->files);
    }
}
