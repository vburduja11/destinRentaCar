<?php

namespace App\Http\Controllers;

use App\Mail\NewsletterConfirm;
use App\Models\NewsletterSubscriber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Footer newsletter (Figma "Newsletter signup"). Double opt-in: the signup only sends a confirmation email;
 * the answer is the same whether or not the address is already on the list, so nobody can probe it.
 */
class NewsletterController extends Controller
{
    public function subscribe(Request $request): RedirectResponse
    {
        $back = redirect()->to(strtok(url()->previous(), '#').'#newsletter');

        if (filled($request->input('website'))) { // honeypot: people never see this field
            return $back->with('newsletter', 'sent');
        }

        $validator = Validator::make(['email' => Str::lower(trim((string) $request->input('email')))], ['email' => ['required', 'email:rfc,filter', 'max:254']], [
            'email.required' => 'Enter your email address.',
            'email.*' => 'Enter a full email address, like name@example.com.',
        ]);
        if ($validator->fails()) {
            return $back->withErrors($validator, 'newsletter')->withInput();
        }
        $email = $validator->validated()['email'];

        $sub = NewsletterSubscriber::firstWhere('email', $email);
        if ($sub?->isActive()) {
            return $back->with('newsletter', 'sent');
        }
        $path = parse_url(url()->previous(), PHP_URL_PATH) ?: '/';
        $sub ??= new NewsletterSubscriber(['email' => $email]);
        $sub->fill(['source' => $sub->source ?? $path, 'confirmed_at' => null, 'unsubscribed_at' => null])->save();

        Mail::to($sub->email)->queue(new NewsletterConfirm($sub));

        return $back->with('newsletter', 'sent');
    }

    public function confirm(string $token): View
    {
        $sub = NewsletterSubscriber::where('token', $token)->firstOrFail();
        $sub->forceFill(['confirmed_at' => $sub->confirmed_at ?? now(), 'unsubscribed_at' => null])->save();

        return view('site.newsletter', ['heading' => "You're subscribed", 'body' => 'Thanks. We will send News from the Emerald Coast to '.$sub->email.' a few times a year. Every email has a one-click unsubscribe link.']);
    }

    public function unsubscribe(string $token): View
    {
        $sub = NewsletterSubscriber::where('token', $token)->firstOrFail();
        $sub->forceFill(['unsubscribed_at' => $sub->unsubscribed_at ?? now()])->save();

        return view('site.newsletter', ['heading' => 'You are unsubscribed', 'body' => 'We will not send any more news to '.$sub->email.'. Booking emails for a trip you have booked still arrive as usual.']);
    }
}
