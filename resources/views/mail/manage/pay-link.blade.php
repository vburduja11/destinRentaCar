<!DOCTYPE html>
<html lang="en"><body style="margin:0;padding:24px;background:#F6FBFA;font-family:Geist,Arial,sans-serif;color:#0F1A1C">
<table role="presentation" width="100%" style="max-width:600px;margin:0 auto;background:#ffffff;border-radius:20px;padding:32px">
<tr><td>
<p style="font-size:14px;color:#007A66;margin:0 0 8px">{{ $business->name() }}</p>
<h1 style="font-size:24px;margin:0 0 12px">Pay for booking {{ $reservation->number }}</h1>
<p style="font-size:16px;line-height:24px;margin:0 0 24px">Your car is kept for you. Pay {{ \App\Support\Money::format($amountCents) }} in full to confirm the booking. The link works for {{ \App\Domain\Manage\PayLinks::HOURS }} hours.</p>
<p style="margin:0 0 24px"><a href="{{ $url }}" style="display:inline-block;background:#0F1A1C;color:#ffffff;text-decoration:none;border-radius:999px;padding:14px 24px;font-weight:600">Pay {{ \App\Support\Money::format($amountCents) }}</a></p>
<p style="font-size:14px;line-height:20px;color:#4A5A5C;margin:0">Card details go straight to Stripe; we never see your card number. Questions: {{ $business->phone() }}.</p>
</td></tr></table>
</body></html>
