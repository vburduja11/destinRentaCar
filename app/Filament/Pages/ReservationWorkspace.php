<?php

namespace App\Filament\Pages;

use App\Domain\Agreements\AgreementStatus;
use App\Domain\Delivery\AirportHandoffs;
use App\Domain\Deposits\DepositCards;
use App\Domain\Deposits\Deposits;
use App\Domain\Deposits\DepositStatus;
use App\Domain\Documents\DocumentKind;
use App\Domain\Documents\Documents;
use App\Domain\Drivers\DriverStatus;
use App\Domain\Drivers\MainDriverIntake;
use App\Domain\Emails\EmailKind;
use App\Domain\Emails\Emails;
use App\Domain\Fleet\UnitAssignment;
use App\Domain\Inspections\InspectionKind;
use App\Domain\Inspections\Inspections;
use App\Domain\Inspections\PickupReadiness;
use App\Domain\Manage\BookingChanges;
use App\Domain\Manage\Cancellation;
use App\Domain\Manage\CancelQuote;
use App\Domain\Manage\ChangeStatus;
use App\Domain\Manage\PayLinks;
use App\Domain\Manage\RejectedDriverRefund;
use App\Domain\Payments\BalancePayments;
use App\Domain\Payments\CashPayments;
use App\Domain\Payments\PaymentGateway;
use App\Domain\Payments\PaymentRecorder;
use App\Domain\Payments\PaymentStatus;
use App\Domain\Reservations\BookingStatus;
use App\Domain\Reservations\ReservationStatus;
use App\Domain\Reservations\StaffEdits;
use App\Enums\StaffRole;
use App\Livewire\Concerns\ShowsGatewayErrors;
use App\Models\AirportHandoff;
use App\Models\BookingChange;
use App\Models\Deposit;
use App\Models\Document;
use App\Models\EmailLog;
use App\Models\LicenseImage;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\LocalTime;
use App\Support\Money;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Spatie\Activitylog\Models\Activity;

/**
 * Figma A05 "Booking workspace" (386:2174, iPad 386:2569): one booking, its progress, the next action,
 * and every linked record one click away (each links back here).
 */
class ReservationWorkspace extends Page
{
    use ShowsGatewayErrors;
    use WithFileUploads;

    protected static ?string $slug = 'reservations/{number}';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.reservations.workspace';

    public const TABS = ['overview' => 'Overview', 'customer' => 'Customer', 'vehicle' => 'Vehicle', 'drivers' => 'Drivers', 'extras' => 'Extras', 'payments' => 'Payments', 'deposit' => 'Deposit', 'delivery' => 'Delivery', 'inspections' => 'Inspections', 'agreements' => 'Agreements', 'documents' => 'Documents', 'emails' => 'Emails', 'activity' => 'Activity'];

    #[Locked]
    public string $number = '';

    #[Url]
    public string $tab = 'overview';

    #[Locked]
    public ?string $clientSecret = null;

    public string $cancelReason = '';

    public string $declineReason = '';

    /** Owner only: why the pickup goes ahead with something missing (kept in the activity log). */
    public string $overrideReason = '';

    public static function canAccess(): bool
    {
        return Auth::user()?->can('reservations.view') ?? false;
    }

    public function mount(string $number): void
    {
        $this->number = $number;
        $this->booking();
        // From the counter's "Take payment" (?pay=1): open the payment dialog straight away.
        if (request()->boolean('pay') && $this->owed() > 0 && Auth::user()?->can('reservations.edit')) {
            $this->payHere(app(BalancePayments::class));
        }
    }

    public function booking(): Reservation
    {
        return Reservation::query()->with(['customer', 'vehicleClass', 'vehicle', 'pickupLocation', 'returnLocation'])->where('number', $this->number)->firstOrFail();
    }

    public function getTitle(): string
    {
        return '#'.$this->number;
    }

    /** The page draws its own Figma header (back link, number, badges, next action). */
    public function getHeading(): string
    {
        return '';
    }

    public function status(): BookingStatus
    {
        return BookingStatus::for($this->booking());
    }

    public function owed(): int
    {
        return app(BalancePayments::class)->owed($this->booking());
    }

    public function payLinkSent(): bool
    {
        return Activity::query()->where('subject_type', Reservation::class)->where('subject_id', $this->booking()->id)->where('description', 'Pay link sent')->exists();
    }

    /**
     * Figma A05 progress: Booked → License OK → Paid → Signed → Out → Returned → Closed.
     *
     * @return list<array{label: string, state: string}> state: done, current or todo
     */
    public function steps(): array
    {
        $r = $this->booking();
        $drivers = $r->drivers()->get();
        $done = [
            'Booked' => true,
            'License OK' => $drivers->isNotEmpty() && $drivers->every(fn ($d) => $d->status === DriverStatus::Approved),
            'Paid' => $this->owed() === 0 && $r->status !== ReservationStatus::PendingPayment,
            'Signed' => $r->agreements()->where('status', AgreementStatus::Signed)->exists(),
            'Out' => in_array($r->status, [ReservationStatus::CheckedOut, ReservationStatus::Returned, ReservationStatus::Closed], true),
            'Returned' => in_array($r->status, [ReservationStatus::Returned, ReservationStatus::Closed], true),
            'Closed' => $r->status === ReservationStatus::Closed,
        ];
        $current = collect($done)->search(fn (bool $d) => ! $d);

        return collect($done)->map(fn (bool $d, string $label) => ['label' => $label, 'state' => $d ? 'done' : ($label === $current ? 'current' : 'todo')])->values()->all();
    }

    public function canStartPickup(): bool
    {
        $r = $this->booking();

        return $r->status === ReservationStatus::Confirmed && $this->owed() === 0;
    }

    /** @return array<string, string> what still stops the car leaving (empty once ready or past pickup) */
    public function pickupMissing(): array
    {
        $r = $this->booking();
        if (! in_array($r->status, [ReservationStatus::Confirmed, ReservationStatus::PendingPayment], true)) {
            return [];
        }

        return app(PickupReadiness::class)->steps($r);
    }

    /** "Place deposit hold" from the not-ready list: the same hold as Payments & Deposits › Place deposit. */
    /** Vehicle tab: the car chosen in "Assign a car" (owner, Dec 10). */
    public ?int $assignVehicleId = null;

    /** @return Collection<int, Vehicle> cars of the booked class free for these dates */
    public function freeCars(): Collection
    {
        return app(UnitAssignment::class)->freeCars($this->booking())
            ->reject(fn ($v) => $v->id === $this->booking()->vehicle_id)->values();
    }

    public function assignVehicle(UnitAssignment $assign): void
    {
        abort_unless($this->user()->can('reservations.edit'), 403);
        $vehicle = Vehicle::query()->find($this->assignVehicleId);
        if ($vehicle === null) {
            $this->addError('assignVehicleId', 'Pick a car first.');

            return;
        }
        try {
            $assign->assign($this->booking(), $vehicle, $this->user());
        } catch (ValidationException $e) {
            Notification::make()->warning()->title('Car not assigned')->body((string) collect($e->errors())->flatten()->first())->send();

            return;
        }
        $this->assignVehicleId = null;
        Notification::make()->success()->title('Car assigned · '.$vehicle->label())->send();
    }

    public function placeDeposit(Deposits $deposits): void
    {
        abort_unless($this->user()->can('payments.view'), 403);
        $r = $this->booking();
        try {
            $deposit = $deposits->place($r, $this->user());
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('Deposit not placed')->body((string) collect($e->errors())->flatten()->first())->send();

            return;
        }
        $card = $deposit->card();
        match ($deposit->status) {
            DepositStatus::Held => Notification::make()->success()->title('Deposit on hold · #'.$r->number)->body(Money::format($deposit->amount_cents).($card ? ' on '.ucfirst($card->brand).' •• '.$card->last4 : '').'.')->send(),
            DepositStatus::NeedsAction => Notification::make()->warning()->title('The bank wants the renter to confirm')->body('Open Payments & Deposits and press "Confirm on this iPad" with the renter.')->send(),
            default => Notification::make()->danger()->title('The card was declined')->body('Ask for another card. Code: '.$deposit->failure_code)->send(),
        };
    }

    public function canOverridePickup(): bool
    {
        return $this->user()->hasRole(StaffRole::Owner->value) && $this->pickupMissing() !== [];
    }

    public function startPickupAnyway(Inspections $inspections): void
    {
        abort_unless($this->canOverridePickup(), 403);
        $this->startInspection($inspections, InspectionKind::Pickup, $this->overrideReason);
    }

    public function canCancel(): bool
    {
        return in_array($this->booking()->status, [ReservationStatus::Confirmed, ReservationStatus::PendingPayment], true);
    }

    public function cancelQuote(): CancelQuote
    {
        return app(Cancellation::class)->staffQuote($this->booking());
    }

    public function requestedChange(): ?BookingChange
    {
        return $this->booking()->changes()->where('status', ChangeStatus::Requested)->latest('id')->first();
    }

    public function stripeKey(): ?string
    {
        return app(PaymentGateway::class)->publishableKey();
    }

    // ----- Actions -----------------------------------------------------------------------------

    public function sendPayLink(PayLinks $links): void
    {
        $this->authorizeEdit();
        try {
            $links->send($this->booking(), $this->user());
        } catch (ValidationException $e) {
            Notification::make()->warning()->title((string) collect($e->errors())->flatten()->first())->send();

            return;
        }
        Notification::make()->success()->title('Pay link sent to '.$this->booking()->customer?->email)->send();
    }

    /** QA BUG-06: email the renter a link to put the deposit hold on another card. */
    public function sendDepositCardLink(DepositCards $cards): void
    {
        $this->authorizeEdit();
        try {
            $cards->sendLink($this->booking(), $this->user());
        } catch (ValidationException $e) {
            Notification::make()->warning()->title((string) collect($e->errors())->flatten()->first())->send();

            return;
        }
        Notification::make()->success()->title('Deposit card link sent to '.$this->booking()->customer?->email)->send();
    }

    /** Documents tab: issue a PDF (first copy, or a new version; earlier versions are kept). */
    public function issueDocument(string $kind, Documents $documents): void
    {
        $this->authorizeEdit();
        $rows = collect($this->documentRows());
        $row = $rows->firstWhere('kind.value', $kind);
        abort_if($row === null, 404);
        $doc = $documents->issue($row['kind'], $this->booking(), $row['source'], $this->user());
        activity()->performedOn($this->booking())->causedBy($this->user())->log($doc->kind->title().' v'.$doc->version.' issued ('.$doc->number.')');
        Notification::make()->success()->title($doc->kind->title().' v'.$doc->version.' ready')->send();
    }

    /** @var array{parking: string, color: string, key_spot: string, key_code: string} Delivery tab: where staff parked the car at the airport. */
    public array $handoff = ['parking' => '', 'color' => '', 'key_spot' => '', 'key_code' => ''];

    /** Delivery tab, airport pickups: save the spot and keys, which sends the renter the welcome email (once). */
    public function recordHandoff(AirportHandoffs $handoffs): void
    {
        $this->authorizeEdit();
        $this->validate([
            'handoff.parking' => ['required', 'string', 'max:200'], 'handoff.color' => ['nullable', 'string', 'max:40'],
            'handoff.key_spot' => ['required', 'string', 'max:200'], 'handoff.key_code' => ['nullable', 'string', 'max:40'],
        ], [], ['handoff.parking' => 'parking spot', 'handoff.key_spot' => 'key spot', 'handoff.key_code' => 'key code']);
        try {
            $handoffs->record($this->booking(), $this->handoff, $this->user());
        } catch (ValidationException $e) {
            $this->addError('handoff.parking', (string) collect($e->errors())->flatten()->first());

            return;
        }
        Notification::make()->success()->title('Saved. The renter has the welcome email with the car and keys.')->send();
    }

    /** @return array{airport: bool, gates: array{license: bool, signed: bool, paid: bool}, record: ?AirportHandoff} */
    public function airportHandoff(): array
    {
        $handoffs = app(AirportHandoffs::class);
        $r = $this->booking();
        $record = AirportHandoff::query()->firstWhere('reservation_id', $r->id);
        if ($record !== null && $this->handoff['parking'] === '') {
            $this->handoff = ['parking' => $record->parking, 'color' => (string) $record->color, 'key_spot' => $record->key_spot, 'key_code' => (string) $record->key_code];
        }

        return ['airport' => $handoffs->isAirport($r), 'gates' => $handoffs->gates($r), 'record' => $record];
    }

    /**
     * Drivers tab, phone or walk-in booking with no driver yet: the renter’s license typed in at the counter.
     *
     * @var array<string, string>
     */
    public array $intake = MainDriverIntake::EMPTY;

    public ?TemporaryUploadedFile $intakeLicense = null;

    public ?TemporaryUploadedFile $intakeInsurance = null;

    public function addMainDriver(MainDriverIntake $intake): void
    {
        abort_unless($this->user()->can('reservations.edit'), 403);
        $r = $this->booking();
        if (! $intake->needsLicense($r)) {
            $this->addError('intake', 'This booking already has its main driver.');

            return;
        }
        $photos = ['front' => 'intakeLicense', 'card' => 'intakeInsurance'];
        $this->intake = MainDriverIntake::clean($this->intake + MainDriverIntake::EMPTY);
        [$rules, $messages, $names] = $intake->rules($r, 'intake', $photos);
        $this->withValidator($intake->after($r, 'intake', $photos, $this->all()))->validate($rules, $messages, $names);
        /** @var TemporaryUploadedFile $license */
        $license = $this->intakeLicense;
        /** @var TemporaryUploadedFile $card */
        $card = $this->intakeInsurance;
        try {
            $driver = $intake->submit($r, $this->intake, $license, $card, $this->user());
        } catch (ValidationException $e) {
            $this->addError('intake', (string) collect($e->errors())->flatten()->first());

            return;
        }
        $this->intake = MainDriverIntake::EMPTY;
        $this->intakeLicense = $this->intakeInsurance = null;
        Notification::make()->success()->title('License added for '.$driver->name)->body('Check it in Driver approval before pickup.')->send();
    }

    /** Drivers tab: the driver whose full ID details are open (after a logged "Show ID details"). */
    public ?int $idDriver = null;

    /** For an incident, ticket or claim: full license and insurance details of a driver on this booking. Logged. */
    public function showIdDetails(int $driverId): void
    {
        abort_unless($this->user()->can('drivers.view'), 403);
        $driver = $this->booking()->drivers()->whereKey($driverId)->first();
        abort_if($driver === null, 404);
        activity()->performedOn($driver)->causedBy($this->user())->log('ID details shown on booking '.$this->booking()->number);
        $this->idDriver = $driver->id;
    }

    public function hideIdDetails(): void
    {
        $this->idDriver = null;
    }

    /** Signed 5-minute link; the photo controller logs each view. */
    public function licensePhotoUrl(LicenseImage $image): string
    {
        return \Illuminate\Support\Facades\URL::temporarySignedRoute('admin.license-image', now()->addMinutes(5), ['image' => $image->public_id]);
    }

    /** Documents tab "Email to renter": the email that carries this document, sent again now. */
    public function emailDocument(string $kind, Emails $emails): void
    {
        $this->authorizeEdit();
        $row = collect($this->documentRows())->firstWhere('kind.value', $kind);
        $email = $row !== null ? EmailKind::forDocument($row['kind']) : null;
        abort_if($email === null, 404);
        $ctx = array_filter(['deposit' => $row['source'] instanceof Deposit ? $row['source'] : null, 'refund' => $row['source'] instanceof Refund ? $row['source'] : null]);
        $logs = $emails->send($email, $this->booking(), $ctx, $this->user());
        $ok = $logs !== [] && $logs[0]->status === 'sent';
        Notification::make()->{$ok ? 'success' : 'danger'}()->title($ok ? $row['kind']->title().' emailed to '.$logs[0]->to : 'The email could not be sent')->send();
    }

    /** @return Collection<int, EmailLog> */
    public function emailLogs(): Collection
    {
        return EmailLog::query()->where('reservation_id', $this->booking()->id)->latest('id')->get();
    }

    /**
     * Every PDF that applies to this booking, with its newest version (null if never issued).
     *
     * @return list<array{kind: DocumentKind, source: ?Model, latest: ?Document, versions: int}>
     */
    public function documentRows(): array
    {
        $documents = app(Documents::class);
        $r = $this->booking();
        $available = $documents->forRenter($r);
        $agreement = $r->agreements()->latest('id')->first();
        if (! array_key_exists('agreement', $available) && $agreement !== null) {
            $available['agreement'] = $agreement;
        }
        $order = array_map(fn (DocumentKind $k) => $k->value, DocumentKind::cases());
        uksort($available, fn ($a, $b) => array_search($a, $order, true) <=> array_search($b, $order, true));

        $rows = [];
        foreach ($available as $key => $source) {
            $kind = DocumentKind::from($key);
            $rows[] = [
                'kind' => $kind,
                'source' => $source,
                'latest' => $documents->latest($r, $kind, $source),
                'versions' => Document::query()->where('reservation_id', $r->id)->where('kind', $kind)->count(),
            ];
        }

        return $rows;
    }

    /** Edit group (QA BUG-08) */
    public string $editPickup = '';

    public string $editReturn = '';

    public string $chargeLabel = '';

    public string $chargeAmount = '';

    public function changeDates(StaffEdits $edits): void
    {
        $this->authorizeEdit();
        $this->validate(['editPickup' => ['required', 'date'], 'editReturn' => ['required', 'date', 'after:editPickup']], [], ['editPickup' => 'pickup', 'editReturn' => 'return']);
        $this->edit(fn () => $edits->changeDates($this->booking(), LocalTime::toUtc($this->editPickup), LocalTime::toUtc($this->editReturn), $this->user()), 'dates',
            fn ($change) => 'Dates changed'.((int) $change->difference_cents === 0 ? '' : ((int) $change->difference_cents > 0 ? ' · charged ' : ' · refunded ').Money::format(abs((int) $change->difference_cents))));
    }

    public function extendTrip(StaffEdits $edits): void
    {
        $this->authorizeEdit();
        $this->validate(['editReturn' => ['required', 'date']], [], ['editReturn' => 'return']);
        $this->edit(fn () => $edits->extend($this->booking(), LocalTime::toUtc($this->editReturn), $this->user()), 'dates',
            fn ($change) => 'Trip extended · charged '.Money::format(max(0, (int) $change->difference_cents)));
    }

    public function addCharge(StaffEdits $edits): void
    {
        $this->authorizeEdit();
        $cents = preg_match('/^\s*\$?\s*(\d{1,6})(?:\.(\d{1,2}))?\s*$/', $this->chargeAmount, $m) === 1 ? (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0') : 0;
        $this->edit(fn () => $edits->addCharge($this->booking(), $this->chargeLabel, $cents, $this->user()), 'chargeAmount', function ($payment) {
            $done = $payment->status === PaymentStatus::Succeeded;
            $title = $done ? 'Charged '.Money::format((int) $payment->amount_cents).' · '.trim($this->chargeLabel) : 'The card was declined. The charge is owed: send a pay link.';
            $this->reset('chargeLabel', 'chargeAmount');

            return $title;
        });
    }

    public function resendConfirmation(StaffEdits $edits): void
    {
        $this->authorizeEdit();
        $this->edit(fn () => $edits->resendConfirmation($this->booking(), $this->user()), 'email', fn () => 'Confirmation sent to '.$this->booking()->customer?->email);
    }

    public function markNoShow(StaffEdits $edits): void
    {
        $this->authorizeEdit();
        $this->edit(fn () => $edits->markNoShow($this->booking(), $this->user()), 'noShow', fn (int $refund) => 'Marked no-show · '.Money::format($refund).' refunded (rule 10)');
    }

    /**
     * @param  \Closure(): mixed  $run
     * @param  \Closure(mixed): string  $done  the success title
     */
    private function edit(\Closure $run, string $field, \Closure $done): void
    {
        try {
            $result = $run();
        } catch (ValidationException $e) {
            $message = (string) collect($e->errors())->flatten()->first();
            $this->addError(array_key_first($e->errors()) ?? $field, $message);
            Notification::make()->warning()->title($message)->send();

            return;
        }
        $this->resetErrorBag();
        Notification::make()->success()->title($done($result))->send();
    }

    /** Rule 19: "Record cash" for the full amount owed, only while the Owner has turned cash on. */
    public function recordCash(CashPayments $cash): void
    {
        $this->authorizeEdit();
        try {
            $payment = $cash->record($this->booking(), $this->user());
        } catch (ValidationException $e) {
            Notification::make()->warning()->title((string) collect($e->errors())->flatten()->first())->send();

            return;
        }
        Notification::make()->success()->title('Cash recorded · '.Money::format((int) $payment->amount_cents))->send();
    }

    public function cashEnabled(): bool
    {
        return app(CashPayments::class)->enabled();
    }

    /** Rule 24: what "Refund · driver not approved" would send back, or null when it does not apply. */
    public function rejectedDriverQuote(): ?CancelQuote
    {
        $refunds = app(RejectedDriverRefund::class);
        if (! $refunds->applies($this->booking())) {
            return null;
        }
        try {
            return $refunds->quote($this->booking());
        } catch (ValidationException) {
            return null;
        }
    }

    public function refundRejectedDriver(RejectedDriverRefund $refunds): void
    {
        $this->authorizeEdit();
        try {
            $quote = $refunds->apply($this->booking(), $this->user());
        } catch (ValidationException $e) {
            Notification::make()->warning()->title((string) collect($e->errors())->flatten()->first())->send();

            return;
        }
        Notification::make()->success()->title('Booking cancelled · '.Money::format($quote->refundCents).' refunded')->send();
    }

    /** "Pay on this iPad": Stripe's Payment Element in a dialog, for the full amount owed. */
    public function payHere(BalancePayments $balances): void
    {
        $this->authorizeEdit();
        try {
            $this->clientSecret = $balances->start($this->booking())->clientSecret;
        } catch (ValidationException $e) {
            Notification::make()->warning()->title((string) collect($e->errors())->flatten()->first())->send();

            return;
        }
        $this->dispatch('open-modal', id: 'pay-here');
    }

    /** After Stripe confirms on the iPad: the server reads the payment back from Stripe. */
    public function paid(PaymentGateway $gateway, PaymentRecorder $recorder): void
    {
        $r = $this->booking();
        foreach (Payment::query()->where('reservation_id', $r->id)->where('purpose', 'balance')->where('status', PaymentStatus::Pending)->get() as $p) {
            $recorder->succeeded($gateway->retrievePaymentIntent((string) $p->stripe_payment_intent_id));
        }
        $this->dispatch('close-modal', id: 'pay-here');
        $this->clientSecret = null;
        $this->owed() === 0
            ? Notification::make()->success()->title('Paid in full · #'.$this->number)->send()
            : Notification::make()->warning()->title('Stripe has not confirmed the payment yet.')->send();
    }

    public function startPickup(Inspections $inspections): void
    {
        $this->startInspection($inspections, InspectionKind::Pickup);
    }

    public function startReturn(Inspections $inspections): void
    {
        $this->startInspection($inspections, InspectionKind::Return);
    }

    public function approveChange(BookingChanges $changes): void
    {
        $this->authorizeEdit();
        $change = $this->requestedChange();
        if ($change === null) {
            return;
        }
        try {
            $done = $changes->approve($change, $this->user());
        } catch (ValidationException $e) {
            Notification::make()->warning()->title((string) collect($e->errors())->flatten()->first())->send();

            return;
        }
        $done->status === ChangeStatus::Applied
            ? Notification::make()->success()->title('Change approved and applied')->send()
            : Notification::make()->danger()->title('The card was not charged. Call the renter.')->persistent()->send();
    }

    public function declineChange(BookingChanges $changes): void
    {
        $this->authorizeEdit();
        $change = $this->requestedChange();
        if ($change !== null) {
            $changes->decline($change, $this->user(), $this->declineReason);
            $this->declineReason = '';
            Notification::make()->success()->title('Change request declined')->send();
        }
    }

    public function cancelBooking(Cancellation $cancellation): void
    {
        $this->authorizeEdit();
        $this->validate(['cancelReason' => ['required', 'string', 'max:255']], ['cancelReason.required' => 'Write why the booking is cancelled.']);
        try {
            $q = $cancellation->cancel($this->booking(), $this->cancelReason, $this->user());
        } catch (ValidationException $e) {
            $this->addError('cancelReason', (string) collect($e->errors())->flatten()->first());

            return;
        }
        $this->dispatch('close-modal', id: 'cancel-booking');
        $this->cancelReason = '';
        Notification::make()->success()->title('Booking cancelled · #'.$this->number)
            ->body($q->refundCents > 0 ? Money::format($q->refundCents).' is on its way back to the card.' : ($q->manualRefund ? 'No refund was sent. Send one from Payments if one is due.' : null))->send();
    }

    // ----- Linked records ------------------------------------------------------------------------

    /** @return list<array{label: string, sub: string, url: string|null, tone: string|null, badge: string|null, icon: string}> */
    public function linked(): array
    {
        $r = $this->booking();
        $agreement = $r->agreements()->where('status', '!=', AgreementStatus::Voided)->latest('id')->first();
        $deposit = $r->deposits()->latest('id')->first();
        $drivers = $r->drivers()->get();
        $main = $drivers->first();
        $inspections = $r->inspections()->get();
        $payments = $r->payments()->get();
        $card = $payments->firstWhere('card_last4', '!=', null);
        $owed = $this->owed();

        $rows = [
            ['label' => 'Customer', 'sub' => (string) $r->customer?->name, 'url' => $r->customer_id ? CustomerProfile::getUrl(['customer' => $r->customer_id]) : null,
                'tone' => $drivers->isNotEmpty() && $drivers->every(fn ($d) => $d->status === DriverStatus::Approved) ? 'success' : null,
                'badge' => $drivers->isNotEmpty() && $drivers->every(fn ($d) => $d->status === DriverStatus::Approved) ? 'License OK' : null, 'icon' => 'drc-customers'],
            ['label' => 'Car', 'sub' => $r->vehicle?->label() ?? $r->vehicleClass->displayName(), 'url' => $r->vehicle_id ? route('filament.admin.resources.vehicles.view', $r->vehicle_id) : null, 'tone' => null, 'badge' => null, 'icon' => 'drc-fleet'],
            ['label' => 'Rental agreement', 'sub' => $agreement ? $agreement->number.' · v'.$agreement->version : 'Not issued', 'url' => $agreement ? Agreements::getUrl(['agreement' => $agreement->id]) : null,
                'tone' => $agreement?->status === AgreementStatus::Signed ? 'success' : ($agreement ? 'warning' : null), 'badge' => $agreement ? ($agreement->status === AgreementStatus::Signed ? 'Signed' : 'Not signed') : null, 'icon' => 'drc-agreements'],
            ['label' => 'Payments', 'sub' => ($card ? ucfirst((string) $card->card_brand).' •• '.$card->card_last4 : 'No card yet').($this->payLinkSent() ? ' · pay link sent' : ''), 'url' => static::getUrl(['number' => $r->number, 'tab' => 'payments']),
                'tone' => $owed > 0 ? 'error' : 'success', 'badge' => $owed > 0 ? 'Awaiting payment' : 'Paid', 'icon' => 'drc-payments'],
            ['label' => 'Deposit hold', 'sub' => $deposit ? Money::format($deposit->amount_cents).' · '.$deposit->status->label() : 'Placed at pickup', 'url' => static::getUrl(['number' => $r->number, 'tab' => 'deposit']),
                'tone' => $deposit && in_array($deposit->status, [DepositStatus::Held, DepositStatus::NeedsAction], true) ? 'info' : null, 'badge' => $deposit ? $deposit->status->label() : 'Not placed', 'icon' => 'drc-lock'],
        ];
        if ($r->pickup_address !== null || $r->return_address !== null) {
            $rows[] = ['label' => 'Delivery job', 'sub' => LocalTime::format($r->pickup_at, 'M j, g:i A').' · custom location', 'url' => null, 'tone' => null, 'badge' => null, 'icon' => 'drc-car'];
        }
        $pickupDone = $inspections->first(fn ($i) => $i->kind === InspectionKind::Pickup && $i->completed_at !== null);
        $rows[] = ['label' => 'Inspections', 'sub' => $inspections->isEmpty() ? 'Pickup inspection due' : $inspections->count().' · '.($pickupDone ? 'pickup done' : 'pickup in progress'),
            'url' => $inspections->isNotEmpty() ? InspectionWizard::getUrl(['inspection' => $inspections->last()->id]) : InspectionsList::getUrl(),
            'tone' => $inspections->isEmpty() && LocalTime::format($r->pickup_at, 'Y-m-d') === LocalTime::now()->format('Y-m-d') ? 'info' : null,
            'badge' => $inspections->isEmpty() && LocalTime::format($r->pickup_at, 'Y-m-d') === LocalTime::now()->format('Y-m-d') ? 'Due today' : null, 'icon' => 'drc-inspections'];
        if ($main !== null) {
            $rows[] = ['label' => 'Driver approval', 'sub' => $drivers->pluck('name')->join(', ').' · license + insurance', 'url' => DriverApproval::getUrl(['driver' => $main->id]),
                'tone' => $drivers->every(fn ($d) => $d->status === DriverStatus::Approved) ? 'success' : 'warning', 'badge' => $drivers->every(fn ($d) => $d->status === DriverStatus::Approved) ? 'Approved' : 'To review', 'icon' => 'drc-driver-approval'];
        }
        $rows[] = ['label' => 'Activity log', 'sub' => 'Every change, who and when', 'url' => static::getUrl(['number' => $r->number, 'tab' => 'activity']), 'tone' => null, 'badge' => null, 'icon' => 'drc-clock'];

        return $rows;
    }

    /** @return Collection<int, Activity> */
    public function activity(): Collection
    {
        $r = $this->booking();

        return Activity::query()->with('causer')
            ->where(fn ($q) => $q->where(fn ($s) => $s->where('subject_type', Reservation::class)->where('subject_id', $r->id))
                ->orWhere(fn ($p) => $p->where('subject_type', Payment::class)->whereIn('subject_id', $r->payments()->pluck('id'))))
            ->latest('id')->limit(100)->get();
    }

    private function startInspection(Inspections $inspections, InspectionKind $kind, ?string $overrideReason = null): void
    {
        $user = $this->user();
        abort_unless($user->can('inspections.view'), 403);
        try {
            $inspection = $inspections->start($this->booking(), $kind, $user, $overrideReason);
        } catch (ValidationException $e) {
            Notification::make()->warning()->title((string) collect($e->errors())->flatten()->first())->send();

            return;
        }
        $this->redirect(InspectionWizard::getUrl(['inspection' => $inspection->id]));
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function authorizeEdit(): void
    {
        abort_unless($this->user()->can('reservations.edit'), 403);
    }
}
