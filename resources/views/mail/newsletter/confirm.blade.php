<!DOCTYPE html>
<html lang="en"><body style="margin:0;padding:24px;background:#F6FBFA;font-family:Geist,Arial,sans-serif;color:#0F1A1C">
<table role="presentation" width="100%" style="max-width:600px;margin:0 auto;background:#ffffff;border-radius:20px;padding:32px">
<tr><td>
<p style="font-size:14px;color:#007A66;margin:0 0 8px">{{ $business->name() }}</p>
<h1 style="font-size:24px;margin:0 0 12px">Confirm your email</h1>
<p style="font-size:16px;line-height:24px;margin:0 0 24px">Tap the button to get News from the Emerald Coast: a few emails a year with new cars, the best times to book and local tips.</p>
<p style="margin:0 0 24px"><a href="{{ $confirmUrl }}" style="display:inline-block;background:#0F1A1C;color:#ffffff;text-decoration:none;border-radius:999px;padding:14px 24px;font-weight:600">Yes, subscribe me</a></p>
<p style="font-size:14px;line-height:20px;color:#4A5A5C;margin:0">Did not sign up? Ignore this email and you will not hear from us. <a href="{{ $unsubscribeUrl }}" style="color:#4A5A5C">Unsubscribe</a></p>
</td></tr></table>
</body></html>
