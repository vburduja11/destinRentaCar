<?php

namespace App\Mail;

use App\Domain\Settings\BusinessIdentity;
use App\Models\NewsletterSubscriber;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

/** Newsletter double opt-in: "Confirm your email". Nothing else is ever sent until this link is tapped. */
class NewsletterConfirm extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public string $confirmUrl;

    public string $unsubscribeUrl;

    public function __construct(public NewsletterSubscriber $subscriber)
    {
        $this->confirmUrl = URL::signedRoute('newsletter.confirm', $subscriber->token);
        $this->unsubscribeUrl = URL::signedRoute('newsletter.unsubscribe', $subscriber->token);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Confirm your email for '.app(BusinessIdentity::class)->name().' news');
    }

    public function content(): Content
    {
        return new Content(html: 'mail.newsletter.confirm', text: 'mail.newsletter.confirm-text', with: ['business' => app(BusinessIdentity::class)]);
    }
}
