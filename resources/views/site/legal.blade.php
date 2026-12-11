{{--
  Legal pages (owner, Dec 10). Terms: the owner's paper form word for word (resources/legal/terms.md).
  Cancellation: rules 7, 10 and 24. Privacy: what the system keeps. A value that isn't set is left out, never guessed.
--}}
@php
    $business = app(\App\Domain\Settings\BusinessIdentity::class);
    $title = ['terms' => 'Rental terms', 'privacy' => 'Privacy', 'cancellation' => 'Cancellation'][$page];
    $call = $business->phone() ? 'Call or text us at <a href="tel:'.e($business->phoneE164()).'">'.e($business->phone()).'</a>' : 'Contact us';
    // A white card; warnings (markdown "> " blocks) get a small red frame (owner, Dec 10).
    $prose = 'mt-8 max-w-[820px] rounded-[28px] border border-border bg-surface px-5 py-6 text-body-m text-ink-secondary shadow-sm lg:px-10 lg:py-9'
        .' [&>*:first-child]:mt-0 [&_a]:font-medium [&_a]:text-ink [&_a]:underline [&_a]:underline-offset-2'
        .' [&_h2]:mb-3 [&_h2]:mt-9 [&_h2]:border-t [&_h2]:border-border [&_h2]:pt-7 [&_h2]:text-h4 [&_h2]:font-semibold [&_h2]:text-ink lg:[&_h2]:text-h3'
        .' [&_li]:mt-1.5 [&_ol]:list-decimal [&_ol]:pl-6 [&_p]:mt-4 [&_strong]:font-semibold [&_strong]:text-ink [&_ul]:list-disc [&_ul]:pl-6 [&_li]:marker:text-gulf-deep'
        .' [&_blockquote]:my-5 [&_blockquote]:rounded-2xl [&_blockquote]:border [&_blockquote]:border-l-4 [&_blockquote]:border-error/30 [&_blockquote]:border-l-error [&_blockquote]:bg-error-bg [&_blockquote]:px-4 [&_blockquote]:py-3.5 [&_blockquote]:text-body-s [&_blockquote]:font-medium [&_blockquote]:text-ink lg:[&_blockquote]:px-5'
        .' [&_blockquote_p]:mt-0 [&_blockquote_ul]:mt-0 [&_blockquote_li]:marker:text-error [&_blockquote_strong]:text-error';
    $c = $cancel;
@endphp
<x-site::page :title="$title">
    <p class="text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep">Legal</p>
    <h1 class="mt-3 text-[40px] font-semibold leading-[44px] tracking-[-0.03em] text-ink lg:text-[56px] lg:leading-[60px]"><x-site::seo-h1>{{ $title }}</x-site::seo-h1></h1>
    <p class="mt-3 text-body-s text-ink-muted">{{ $business->name() }} · {{ $business->addressOneLine() }}</p>

    @switch($page)
        @case('terms')
            <div class="{{ $prose }}">{!! $termsHtml !!}</div>
            @break

        @case('cancellation')
            <div class="{{ $prose }}">
                <h2>Cancelling your booking</h2>
                @if ($c['free_hours'] !== null && $c['late_pct'] !== null)
                    <ul>
                        <li>Cancel up to {{ $c['free_hours'] }} hours before pickup and you get a full refund.</li>
                        <li>Cancel later than that and you get {{ $c['late_pct'] }}% of what you paid back.</li>
                        @if ($c['no_show_pct'] !== null)
                            <li>{{ $c['no_show_pct'] === 0 ? 'No refund for a no-show' : 'A no-show gets '.$c['no_show_pct'].'% of what you paid back' }}: if you don't pick the car up and don't cancel.</li>
                        @endif
                    </ul>
                    <p>Cancel in <a href="{{ route('booking.manage') }}">Manage My Booking</a>. The refund goes back to the card you paid with.</p>
                @else
                    <p>{!! $call !!} to cancel, and we will tell you your refund.</p>
                @endif

                <h2>Changing your booking</h2>
                <p>Change your dates or extras in <a href="{{ route('booking.manage') }}">Manage My Booking</a>. A change that costs more is paid in full when you save it.{{ $c['instant'] ? ' Most changes are confirmed straight away.' : '' }}</p>

                @if ($c['rejected'] !== null)
                    <h2>If a driver isn't approved</h2>
                    <p>Our team checks every driver's license by hand. If we can't approve the driver, we cancel the booking with {{ ['full' => 'a full refund', 'cancellation_policy' => 'a refund under the cancellation rules above', 'none' => 'no refund'][$c['rejected']] ?? 'a refund under our rules' }}{{ $c['rejected'] === 'full' ? ', and any deposit hold is released' : '' }}.</p>
                @endif

                @if ($c['release_hours'] !== null)
                    <h2>Your deposit hold</h2>
                    <p>The deposit hold placed at pickup is released within {{ $c['release_hours'] }} hours after the return inspection, less any charges in the rental terms.</p>
                @endif

                <p>Questions? {!! $call !!}.</p>
            </div>
            @break

        @case('privacy')
            <div class="{{ $prose }}">
                <h2>What we keep</h2>
                <ul>
                    <li>Your name, email, phone and address, to run your booking.</li>
                    <li>Your driver's license and insurance card photos, which our team checks by hand. Every view of a license photo is logged.</li>
                    <li>Your license number, date of birth and insurance policy number are encrypted, and we only show the last 4 characters.</li>
                    <li>Your rental agreement, its signature, and the vehicle inspection photos.</li>
                </ul>

                <h2>Payments</h2>
                <p>Card payments are handled by Stripe. Your card number never touches our server: we keep only the card brand, last 4 digits, expiry and card type.</p>

                @if ($retentionDays !== null)
                    <h2>How long we keep it</h2>
                    <p>License photos are deleted {{ $retentionDays }} days after your trip closes. We keep booking and payment records as the law requires.</p>
                @endif

                <h2>Emails and cookies</h2>
                <ul>
                    <li>We email you about your booking. We don't send text messages.</li>
                    <li>Our newsletter is only sent if you sign up and confirm by email, and every email has an unsubscribe link.</li>
                    <li>Google Analytics loads only after you accept cookies.</li>
                </ul>

                <h2>Sharing</h2>
                <p>We never sell your information. We share it only with Stripe to take payments and when the law requires it.</p>

                <h2>Your choices</h2>
                <p>{!! $call !!} to see a copy of your information or ask us to delete it.</p>
            </div>
            @break
    @endswitch

    @if ($updated)
        <x-site::last-updated :updated="$updated" class="mt-10" />
    @endif
</x-site::page>
