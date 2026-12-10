<?php

namespace App\Mail;

use App\Domain\Emails\EmailMessage;
use App\Domain\Settings\BusinessIdentity;
use App\Support\LocalTime;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Settings › Operations › "Send a test email": proves the SMTP settings work, in the shared layout. */
class SmtpTest extends Mailable
{
    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Test email from '.app(BusinessIdentity::class)->name());
    }

    public function content(): Content
    {
        $mailer = (string) config('mail.default');

        return new Content(html: 'mail.booking', text: 'mail.booking-text', with: [
            'm' => new EmailMessage(
                subject: 'Test email',
                eyebrow: 'Email settings', heading: 'Email is working',
                intro: 'This test was sent from the admin. If you can read it, booking emails will reach renters and staff.',
                rows: [['Sent', LocalTime::format(now(), 'M j, Y g:i A')], ['Mailer', $mailer], ['Server', (string) config("mail.mailers.{$mailer}.host", '—')]],
                pill: 'Test', tone: 'info',
            ),
            'staff' => true,
            'business' => app(BusinessIdentity::class),
        ]);
    }
}
