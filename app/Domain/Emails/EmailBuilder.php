<?php

namespace App\Domain\Emails;

use App\Domain\Agreements\AgreementSigning;
use App\Domain\Deposits\DepositStatus;
use App\Domain\Documents\DocumentFacts;
use App\Domain\Documents\DocumentKind;
use App\Domain\Drivers\DriverStatus;
use App\Domain\Inspections\InspectionKind;
use App\Domain\Manage\PayLinks;
use App\Domain\Settings\BusinessIdentity;
use App\Domain\Site\Seo\SiteFacts;
use App\Filament\Pages\DriverApproval;
use App\Filament\Pages\PaymentsDeposits;
use App\Filament\Pages\ReservationWorkspace;
use App\Models\Deposit;
use App\Models\Driver;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Reservation;
use App\Support\LocalTime;
use App\Support\Money;
use Illuminate\Support\Facades\URL;

/**
 * The words of each email (Figma emails 434:1375…). Money and dates come from the booking, never typed here;
 * a value the owner has not set yet shows as "Set at pickup" rather than a made-up amount.
 *
 * Renter buttons open "Find my booking" with the number filled in (the renter confirms by email), so a
 * forwarded email never opens the booking by itself. Only the pay link (C12) carries its own 72-hour link.
 */
final class EmailBuilder
{
    public function __construct(private readonly BusinessIdentity $business) {}

    /** @param array<string, mixed> $ctx */
    public function build(EmailKind $kind, Reservation $r, array $ctx = []): EmailMessage
    {
        $r->loadMissing(['customer', 'vehicleClass', 'vehicle', 'pickupLocation', 'returnLocation']);
        $f = new DocumentFacts($r);
        $first = strtok((string) $r->customer?->name, ' ') ?: 'there';
        $no = '#'.$r->number;
        $car = $r->vehicleClass->displayName();
        $trip = LocalTime::format($r->pickup_at, 'M j, g:i A').' → '.LocalTime::format($r->return_at, 'M j, g:i A');
        $manage = route('booking.manage', ['number' => $r->number]);
        $admin = ReservationWorkspace::getUrl(['number' => $r->number]);
        $phone = (string) $this->business->phone();
        $deposit = $f->depositAmount();

        return match ($kind) {
            EmailKind::BookingConfirmed => new EmailMessage(
                subject: "You're booked: {$car}, ".LocalTime::format($r->pickup_at, 'M j')." ({$no})",
                eyebrow: 'Booking confirmed', heading: "You're booked, {$first}",
                intro: 'Here are your trip details. Your confirmation PDF is attached.',
                rows: [['Booking', $no], ['Car', $car], ['Trip', $trip], ['Pick up', $f->pickupPlace()],
                    ['Paid', Money::format($f->paid()).' · '.$f->cardLine()], ['Deposit hold at pickup', $deposit !== null ? (string) Money::format($deposit) : 'Set at pickup']],
                buttonLabel: 'Manage my booking', buttonUrl: $manage,
                note: "Next step: upload each driver's driver's license and insurance card so staff can approve them before pickup.",
                pill: 'Paid in full', tone: 'ok',
                documents: [['kind' => DocumentKind::Confirmation, 'source' => null]], calendar: true,
            ),
            EmailKind::PaymentReceipt => $this->receipt($r, $f, $no, $manage, $ctx['payment'] ?? null),
            EmailKind::LicenseApproved => new EmailMessage(
                subject: 'License approved for booking '.$no,
                eyebrow: 'Driver approved', heading: 'Your license is approved',
                intro: "Staff checked the driver's license and insurance card. You are all set for pickup.",
                rows: [['Driver', $this->driver($ctx)->name ?? (string) $r->customer?->name], ['Booking', $no], ['Checked by', $this->business->name().' staff']],
                buttonLabel: 'View booking', buttonUrl: $manage, pill: 'Approved', tone: 'ok',
            ),
            EmailKind::NewPhotoNeeded => new EmailMessage(
                subject: 'Action needed: a new license photo for '.$no,
                eyebrow: 'New photo needed', heading: 'Please upload a clearer photo',
                intro: trim(($this->driver($ctx)?->review_reason !== null ? 'We could not use the photo: '.rtrim((string) $this->driver($ctx)->review_reason, '.').'. ' : '').'Take a new photo in good light with all four corners showing.'),
                rows: [['Driver', $this->driver($ctx)->name ?? ''], ['Needed', "Driver's license photo"], ['Booking', $no]],
                buttonLabel: 'Upload new photo', buttonUrl: $manage, note: 'We never put license images in emails.', pill: 'Action needed', tone: 'warn',
            ),
            EmailKind::LicenseNotApproved => new EmailMessage(
                subject: 'Driver not approved on booking '.$no,
                eyebrow: 'Driver not approved', heading: 'We could not approve '.($this->driver($ctx)->name ?? 'this driver'),
                intro: 'This driver can’t drive the car. Upload a valid license, or remove the driver from your booking.',
                rows: [['Driver', $this->driver($ctx)->name ?? ''], ['Reason', (string) ($this->driver($ctx)->review_reason ?? '—')], ['Booking', $no]],
                buttonLabel: 'Fix driver details', buttonUrl: $manage, note: "Questions? Call {$phone}.", pill: 'Not approved', tone: 'danger',
            ),
            EmailKind::AgreementReady => $this->agreementReady($r, $f, $no, $manage),
            EmailKind::PickupReminder => new EmailMessage(
                subject: 'See you tomorrow at '.LocalTime::format($r->pickup_at, 'g:i A').' ('.$no.')',
                eyebrow: 'Pickup reminder', heading: 'See you tomorrow at '.LocalTime::format($r->pickup_at, 'g:i A'),
                intro: "Bring each driver's driver's license, your insurance card and the card you paid with for the deposit hold.",
                rows: [['Where', $f->pickupPlace()], ['When', LocalTime::format($r->pickup_at, 'D, M j · g:i A')], ['Car', $car]],
                buttonLabel: 'Get directions', buttonUrl: $this->business->directionsUrl(), note: "Running late? Call {$phone}.", pill: 'Tomorrow', tone: 'brand',
            ),
            EmailKind::DepositHoldPlaced => $this->holdPlaced($r, $no, $manage, $ctx['deposit'] ?? null),
            EmailKind::TripComplete => $this->tripComplete($r, $f, $first, $manage, $ctx['deposit'] ?? null),
            EmailKind::ReviewRequest => $this->reviewRequest($r, $first),
            EmailKind::AdditionalCharges => $this->charges($r, $f, $manage),
            EmailKind::RefundIssued => $this->refund($r, $no, $manage, $ctx['refund'] ?? null),
            EmailKind::PayLink => new EmailMessage(
                subject: 'Pay to confirm booking '.$no,
                eyebrow: 'Payment needed', heading: 'Pay to confirm your booking',
                intro: 'We made this booking for you by phone. Pay in full to confirm it.',
                rows: [['Booking', $no], ['Car', $car], ['Trip', $trip], ['Total', (string) Money::format((int) ($ctx['amount'] ?? 0))]],
                buttonLabel: 'Pay '.Money::format((int) ($ctx['amount'] ?? 0)).' securely', buttonUrl: (string) ($ctx['url'] ?? $manage),
                note: 'Secure payment by Stripe; we never see your card number. Link expires in '.PayLinks::hours().' hours.',
                pill: 'Awaiting payment', tone: 'warn',
            ),
            EmailKind::DepositCardLink => new EmailMessage(
                subject: 'Card for the deposit · booking '.$no,
                eyebrow: 'Deposit card', heading: 'Choose the card for your deposit',
                intro: 'You can put the refundable deposit hold on a different card from the one you paid with. Nothing is charged now.',
                rows: [['Booking', $no], ['Car', $car], ['Trip', $trip]],
                buttonLabel: 'Add the deposit card', buttonUrl: (string) ($ctx['url'] ?? $manage),
                note: 'Secure card entry by Stripe; we never see your card number. Link expires in '.PayLinks::hours().' hours.',
                pill: 'Action needed', tone: 'info',
            ),
            EmailKind::GoodToGo, EmailKind::AirportDropOff, EmailKind::StaffReadyToDeliver => app(AirportEmails::class)->build($kind, $r, $f, $ctx),
            EmailKind::StaffNewBooking => new EmailMessage(
                subject: "New booking {$no} · ".$r->customer?->name,
                eyebrow: 'New booking', heading: $no.' · '.$r->customer?->name,
                intro: ($f->balance() === 0 ? 'Paid in full online.' : 'Awaiting payment.').' '.$this->driversWaiting($r).'.',
                rows: [['Car', $r->vehicle?->label() ?? $car], ['Trip', $trip],
                    ['Paid', Money::format($f->paid()).' · '.$f->cardLine()], ['Drivers', (string) $r->drivers()->count()]],
                buttonLabel: 'Open booking', buttonUrl: $admin, pill: 'New', tone: 'brand',
            ),
            EmailKind::DocumentExpired => new EmailMessage(
                subject: 'Action needed: a new '.$this->documents($ctx).' for '.$no,
                eyebrow: 'Document expired', heading: 'Please send a valid '.$this->documents($ctx),
                intro: $this->expiryLines($ctx, 'Your').' Upload a photo of the new card and its end date before pickup. The car cannot leave until our team has checked it.',
                rows: [['Driver', $this->driver($ctx)->name ?? ''], ['Needed', ucfirst($this->documents($ctx))], ['Booking', $no], ['Pick up', LocalTime::format($r->pickup_at, 'D, M j · g:i A')]],
                buttonLabel: 'Upload the new card', buttonUrl: $manage, note: 'We never put license images in emails.', pill: 'Action needed', tone: 'warn',
            ),
            EmailKind::StaffDocumentExpired => new EmailMessage(
                subject: 'Document expired: '.($this->driver($ctx)->name ?? '').' ('.$no.')',
                eyebrow: 'Nightly document check', heading: ($this->driver($ctx)->name ?? 'A driver').' needs a new '.$this->documents($ctx),
                intro: $this->expiryLines($ctx, 'The').' The driver is set to "Expired" and the renter was emailed a link to send a new one.',
                rows: [['Booking', $no], ['Driver', $this->driver($ctx)->name ?? ''], ['Pick up', LocalTime::format($r->pickup_at, 'D, M j · g:i A')]],
                buttonLabel: 'Open the booking', buttonUrl: $admin, note: 'Pickup stays blocked until a new document is approved.', pill: 'To review', tone: 'warn',
            ),
            EmailKind::StaffLicenseToReview => new EmailMessage(
                subject: (isset($ctx['overdue']) ? 'Waiting over '.$ctx['overdue'].' hours · ' : '').'License to review: '.($this->driver($ctx)->name ?? '').' ('.$no.')',
                eyebrow: 'License to review', heading: 'Review '.($this->driver($ctx)->name ?? 'a driver'),
                intro: (isset($ctx['overdue']) ? 'Still waiting: we aim to check within '.$ctx['overdue'].' hours (rule 23). ' : '')."Driver's license and insurance card uploaded. Pickup ".$r->pickup_at->diffForHumans(['parts' => 1]).'.',
                rows: [['Booking', $no], ['Driver', ($this->driver($ctx)->name ?? '').($this->driver($ctx) !== null && $this->driver($ctx)->email !== $r->customer?->email ? ' (additional)' : '')],
                    ['Pick up', LocalTime::format($r->pickup_at, 'D, M j · g:i A')]],
                buttonLabel: 'Review license', buttonUrl: DriverApproval::getUrl($this->driver($ctx) ? ['driver' => $this->driver($ctx)->id] : []),
                note: 'Images open in the admin only. They are never sent by email.', pill: 'To review', tone: 'warn',
            ),
            EmailKind::StaffPaymentFailed => new EmailMessage(
                subject: 'Charge failed on '.$no.' · '.Money::format((int) ($ctx['amount'] ?? 0)),
                eyebrow: 'Payment failed', heading: 'Charge failed · '.Money::format((int) ($ctx['amount'] ?? 0)),
                intro: (string) ($ctx['what'] ?? 'A card charge was declined.'),
                rows: array_filter([['Booking', $no], ['Card', (string) ($ctx['card'] ?? $f->cardLine())], ['Reason', (string) ($ctx['reason'] ?? 'Declined')],
                    isset($ctx['pay_link_at']) ? ['Pay link', 'Sent '.$ctx['pay_link_at']] : null]),
                buttonLabel: 'Open payments', buttonUrl: PaymentsDeposits::getUrl(['tab' => 'payments']), pill: 'Failed', tone: 'danger',
            ),
            EmailKind::StaffDepositExpiring => $this->depositExpiring($r, $no, $admin, $ctx['deposit'] ?? null),
            EmailKind::StaffDisputeOpened => new EmailMessage(
                subject: 'Dispute opened on '.$no,
                eyebrow: 'Dispute opened', heading: 'Dispute · '.Money::format((int) ($ctx['amount'] ?? 0)),
                intro: 'The card holder disputed a charge. Answer it in Stripe before the deadline, with the signed agreement and inspection report.',
                rows: [['Booking', $no], ['Reason', (string) ($ctx['reason'] ?? '—')], ['Respond by', (string) ($ctx['due'] ?? 'See Stripe')]],
                buttonLabel: 'Open booking', buttonUrl: $admin, note: 'The agreement and inspection PDFs are in the booking’s Documents tab.', pill: 'Dispute', tone: 'danger',
            ),
        };
    }

    /** @param array<string, mixed> $ctx */
    /** @param array<string, mixed> $ctx "license", "insurance" or "license and insurance" */
    private function documents(array $ctx): string
    {
        return implode(' and ', (array) ($ctx['documents'] ?? ['license']));
    }

    /** @param array<string, mixed> $ctx "Your license ends on Jun 12, 2027, before your trip ends." per document */
    private function expiryLines(array $ctx, string $whose): string
    {
        $d = $this->driver($ctx);

        return collect((array) ($ctx['documents'] ?? []))->map(function (string $doc) use ($d, $whose) {
            $date = $doc === 'license' ? $d?->license_expires : $d?->insurance_expires;

            return $whose.' '.$doc.($date ? ' ends on '.$date->format('M j, Y').', before your trip ends.' : ' has no end date on file.');
        })->join(' ');
    }

    /** @param array<string, mixed> $ctx */
    private function driver(array $ctx): ?Driver
    {
        return ($ctx['driver'] ?? null) instanceof Driver ? $ctx['driver'] : null;
    }

    private function driversWaiting(Reservation $r): string
    {
        $waiting = $r->drivers()->where('status', DriverStatus::Pending)->count();

        return $waiting === 0 ? 'No licenses waiting' : $waiting.' '.str('driver')->plural($waiting).' need license review';
    }

    private function receipt(Reservation $r, DocumentFacts $f, string $no, string $manage, mixed $payment): EmailMessage
    {
        $p = $payment instanceof Payment ? $payment : $f->payments()->last();
        $amount = (int) ($p->amount_cents ?? 0);

        return new EmailMessage(
            subject: 'Receipt: '.Money::format($amount).' for '.$no,
            eyebrow: 'Payment receipt', heading: 'We received '.Money::format($amount),
            intro: 'Thanks. Your invoice and receipt are attached as a PDF.',
            rows: [['Booking', $no], ['Amount', (string) Money::format($amount)], ['Paid with', DocumentFacts::card($p?->card_brand, $p?->card_last4)],
                ['Date', $p?->paid_at ? LocalTime::format($p->paid_at, 'M j, Y · g:i A') : '—'], ['Balance due', (string) Money::format($f->balance())]],
            buttonLabel: 'View receipt', buttonUrl: $manage, pill: 'Paid', tone: 'ok',
            documents: [['kind' => DocumentKind::Invoice, 'source' => null]],
        );
    }

    private function agreementReady(Reservation $r, DocumentFacts $f, string $no, string $manage): EmailMessage
    {
        $agreement = $f->agreement();
        $online = app(AgreementSigning::class)->signsOnline($r);
        $url = $online ? URL::signedRoute('booking.agreement', ['number' => $r->number]) : $manage;

        return new EmailMessage(
            subject: ($online ? 'Sign your rental agreement' : 'Read your rental agreement').' ('.$no.')',
            eyebrow: 'Rental agreement', heading: $online ? 'Sign your agreement before pickup' : 'Read your agreement before pickup',
            intro: $online ? 'Read and sign it online. It takes a few minutes and pickup is quicker.' : 'Read it at home so signing at the counter takes a minute. You sign on the iPad at pickup.',
            rows: [['Agreement', ($agreement->number ?? 'RA-'.$f->digits()).' · 4 pages'], ['Booking', $no], ['Pick up', LocalTime::format($r->pickup_at, 'D, M j · g:i A')]],
            buttonLabel: $online ? 'Read and sign' : 'Read agreement', buttonUrl: $url, pill: 'Ready', tone: 'info',
        );
    }

    private function holdPlaced(Reservation $r, string $no, string $manage, mixed $deposit): EmailMessage
    {
        $d = $deposit instanceof Deposit ? $deposit : $r->deposits()->latest('attempt')->first();

        return new EmailMessage(
            subject: 'Deposit hold placed for '.$no.' (not a charge)',
            eyebrow: 'Deposit hold', heading: 'Hold placed, not a charge',
            intro: 'We placed a deposit hold on your card at pickup. It is released after you return the car, minus any charges under agreement term 4.',
            rows: [['Hold', (string) Money::format((int) $d?->amount_cents)], ['Card', DocumentFacts::card($d?->card_brand, $d?->card_last4)],
                ['Placed', $d?->placed_at ? LocalTime::format($d->placed_at, 'M j, Y · g:i A') : '—']],
            buttonLabel: 'View receipt', buttonUrl: $manage, pill: 'Hold', tone: 'info',
            documents: [['kind' => DocumentKind::DepositHold, 'source' => $d]],
        );
    }

    private function tripComplete(Reservation $r, DocumentFacts $f, string $first, string $manage, mixed $deposit): EmailMessage
    {
        $d = $deposit instanceof Deposit ? $deposit : $r->deposits()->where('status', '!=', DepositStatus::Replaced)->latest('attempt')->first();
        $kept = (int) ($d->kept_cents ?? 0);
        $returned = $f->inspection(InspectionKind::Return)?->completed_at;

        return new EmailMessage(
            subject: 'Thanks for renting with us ('.'#'.$r->number.')',
            eyebrow: 'Trip complete', heading: "Thanks, {$first}",
            intro: 'The car is back and checked in. We released your deposit hold'.($kept > 0 ? ', minus the charges on the attached notice.' : '.'),
            rows: [['Returned', $returned ? LocalTime::format($returned, 'M j, Y · g:i A') : '—'],
                ['Hold released', (string) Money::format(max(0, (int) $d?->amount_cents - $kept))], ['Kept for charges', (string) Money::format($kept)]],
            buttonLabel: 'View release notice', buttonUrl: $manage, note: 'When the hold drops off depends on your bank.', pill: 'Complete', tone: 'ok',
            documents: $d !== null ? [['kind' => DocumentKind::DepositRelease, 'source' => $d]] : [],
        );
    }

    /** C16 (SEO phase 2): a short ask for a Google review, sent only after a good return (BookingNotifier). */
    private function reviewRequest(Reservation $r, string $first): EmailMessage
    {
        return new EmailMessage(
            subject: 'How was your trip, '.$first.'?',
            eyebrow: 'Thank you', heading: 'Enjoyed the car?',
            intro: 'Thanks for renting with '.app(BusinessIdentity::class)->name().'. If the trip went well, a short Google review helps other visitors find us. It takes about a minute.',
            rows: [['Booking', '#'.$r->number]],
            buttonLabel: 'Leave a Google review', buttonUrl: (string) $this->reviewUrl(), note: 'Something not right? Just reply to this email and we will make it right.', pill: 'Review', tone: 'ok',
        );
    }

    public function reviewUrl(): ?string
    {
        $url = app(SiteFacts::class)->text('business.google_review_url');
        if ($url === null || ! filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }

        return $url.(str_contains($url, '?') ? '&' : '?').'utm_source=email&utm_medium=email&utm_campaign=review_request';
    }

    private function charges(Reservation $r, DocumentFacts $f, string $manage): EmailMessage
    {
        $rows = $f->returnLines()->map(fn ($l) => [(string) $l->label, (string) Money::format($l->amount_cents)])->values()->all();
        $total = (int) $f->returnLines()->sum('amount_cents') + $f->returnTax();
        $kept = (int) $r->deposits()->sum('kept_cents');
        $rows[] = [$f->returnTaxLabel(), (string) Money::format($f->returnTax())];
        $rows[] = ['Total', (string) Money::format($total)];
        $rows[] = ['Paid from', $kept > 0 ? 'Deposit hold · '.DocumentFacts::card($r->deposits()->latest('attempt')->value('card_brand'), $r->deposits()->latest('attempt')->value('card_last4')) : 'Card saved at booking'];

        return new EmailMessage(
            subject: 'Charges after your return ('.'#'.$r->number.')',
            eyebrow: 'Additional charges', heading: 'Charges after your return',
            intro: 'The return inspection found items under agreement term 4. Every line has photos or a notice behind it.',
            rows: $rows, buttonLabel: 'See photos and invoice', buttonUrl: $manage,
            note: 'Questions or disputes: reply within 14 days or call '.$this->business->phone().'.', pill: 'Charged', tone: 'warn',
            documents: [['kind' => DocumentKind::AdditionalCharges, 'source' => null]],
        );
    }

    private function refund(Reservation $r, string $no, string $manage, mixed $refund): EmailMessage
    {
        $rf = $refund instanceof Refund ? $refund : $r->refunds()->latest('id')->first();
        $rf?->loadMissing('payment');

        return new EmailMessage(
            subject: 'Refund of '.Money::format((int) $rf?->amount_cents).' for '.$no,
            eyebrow: 'Refund', heading: 'We refunded '.Money::format((int) $rf?->amount_cents),
            intro: rtrim((string) ($rf->reason ?? 'Refund'), '.').'. The refund goes back to the card that paid.',
            rows: [['Refund', (string) Money::format((int) $rf?->amount_cents)], ['To', DocumentFacts::card($rf?->payment?->card_brand, $rf?->payment?->card_last4)], ['Booking', $no]],
            buttonLabel: 'View refund receipt', buttonUrl: $manage, note: 'When it shows depends on your bank.', pill: 'Refunded', tone: 'info',
            documents: $rf !== null ? [['kind' => DocumentKind::Refund, 'source' => $rf]] : [],
        );
    }

    private function depositExpiring(Reservation $r, string $no, string $admin, mixed $deposit): EmailMessage
    {
        $d = $deposit instanceof Deposit ? $deposit : $r->deposits()->latest('attempt')->first();

        return new EmailMessage(
            subject: 'Deposit hold expiring on '.$no,
            eyebrow: 'Deposit expiring', heading: 'Hold expires '.($d?->expires_at ? LocalTime::format($d->expires_at, 'M j, g:i A') : 'soon'),
            intro: 'The car is still out and the card hold will lapse. Place a new hold or settle the deposit.',
            rows: [['Booking', $no], ['Hold', (string) Money::format((int) $d?->amount_cents)], ['Card', DocumentFacts::card($d?->card_brand, $d?->card_last4)],
                ['Return due', LocalTime::format($r->return_at, 'D, M j · g:i A')]],
            buttonLabel: 'Open booking', buttonUrl: $admin, pill: 'Expiring', tone: 'warn',
        );
    }
}
