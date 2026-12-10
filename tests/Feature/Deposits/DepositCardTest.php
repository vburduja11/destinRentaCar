<?php

use App\Domain\Deposits\DepositCards;
use App\Domain\Deposits\Deposits;
use App\Domain\Emails\EmailKind;
use App\Domain\Manage\ManageAccess;
use App\Filament\Pages\ReservationWorkspace;
use App\Jobs\ProcessStripeEvent;
use App\Livewire\Manage\DepositCard;
use App\Mail\BookingEmail;
use App\Models\StripeEvent;
use App\Support\LocalTime;
use Database\Seeders\FleetCatalogSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
| QA BUG-06: the deposit hold on a different card from the one the trip was paid with. The renter saves the
| card in Manage My Booking (a Stripe SetupIntent, card only); staff can email the link from the workspace.
| Only the Stripe IDs, brand, last 4, expiry and funding are kept.
*/

beforeEach(function () {
    seedSettings();
    $this->seed(FleetCatalogSeeder::class);
    $this->travelTo(LocalTime::toUtc('2027-06-10 09:00'));
    setPolicy('money.deposit_default_cents', 25000);
    Mail::fake();
    $this->r = bookingWithSavedCard($this);
    $this->cards = app(DepositCards::class);
});

it('starts a card-only SetupIntent for the renter, with an idempotency key, and remembers it on the booking', function () {
    $intent = $this->cards->start($this->r);

    expect($intent->id)->toStartWith('seti_fake_')
        ->and($intent->clientSecret)->toStartWith($intent->id.'_secret_')
        ->and($this->gateway->setupRequests)->toHaveCount(1)
        ->and(array_key_first($this->gateway->setupRequests))->toBe('res:DRC-10458:deposit-card:1:'.$this->r->id)
        ->and(reset($this->gateway->setupRequests))->toMatchArray(['customer' => 'cus_fake_drc10458', 'metadata' => ['booking' => 'DRC-10458', 'purpose' => 'deposit_card', 'environment' => 'testing']])
        ->and($this->r->fresh()->deposit_setup_intent_id)->toBe($intent->id);

    // Reloading the page reuses the same open intent.
    expect($this->cards->start($this->r->fresh())->id)->toBe($intent->id);
});

it('keeps only the Stripe IDs and the card summary once the card is saved, and logs it', function () {
    $intent = $this->cards->start($this->r);
    $this->gateway->completeSetup($intent->id, 'mastercard', '4444', 'debit');

    $this->cards->refresh($this->r->fresh());

    $r = $this->r->fresh();
    expect($r->deposit_payment_method_id)->toStartWith('pm_fake_')
        ->and([$r->deposit_card_brand, $r->deposit_card_last4, $r->deposit_card_exp_month, $r->deposit_card_exp_year, $r->deposit_card_funding])->toBe(['mastercard', '4444', 12, 2030, 'debit'])
        ->and($r->deposit_setup_intent_id)->toBeNull()
        ->and(Activity::query()->where('subject_id', $r->id)->where('description', 'Deposit card saved · Mastercard ending 4444')->exists())->toBeTrue();
});

it('places the deposit hold on the deposit card, not the card the trip was paid with', function () {
    $intent = $this->cards->start($this->r);
    $this->gateway->completeSetup($intent->id, 'mastercard', '4444');
    $this->cards->refresh($this->r->fresh());

    app(Deposits::class)->place($this->r->fresh(), counterStaff());

    $hold = collect($this->gateway->requests)->firstWhere('manual_capture', true);
    expect($hold['payment_method'])->toBe($this->r->fresh()->deposit_payment_method_id)->not->toBe('pm_fake_saved')
        ->and($hold['customer'])->toBe('cus_fake_drc10458');
});

it('does nothing while the SetupIntent is not finished', function () {
    $this->cards->start($this->r);

    $this->cards->refresh($this->r->fresh());

    expect($this->r->fresh()->deposit_payment_method_id)->toBeNull();
});

it('saves the card from the setup_intent.succeeded webhook', function () {
    $intent = $this->cards->start($this->r);
    $this->gateway->completeSetup($intent->id, 'amex', '0005');
    $event = StripeEvent::create(['stripe_id' => 'evt_setup_1', 'type' => 'setup_intent.succeeded', 'object_id' => $intent->id, 'payload' => []]);

    ProcessStripeEvent::dispatchSync($event->id);

    expect($this->r->fresh()->deposit_card_last4)->toBe('0005')
        ->and($event->fresh()->processed_at)->not->toBeNull();
});

it('shows the Manage My Booking deposit card page and saves the card when Stripe is done', function () {
    app(ManageAccess::class)->grant($this->r);

    $this->get(route('manage.deposit-card', $this->r->number))->assertOk()
        ->assertSee('Card for the deposit')->assertSee('$250.00')->assertSee('data-mode="setup"', false);

    $page = Livewire::test(DepositCard::class, ['number' => $this->r->number]);
    $this->gateway->completeSetup((string) $this->r->fresh()->deposit_setup_intent_id, 'mastercard', '4444');
    $page->call('saved')->assertRedirect(route('manage.dashboard', $this->r->number));

    expect($this->r->fresh()->deposit_card_last4)->toBe('4444');
});

it('links to the deposit card page from the Manage My Booking dashboard', function () {
    app(ManageAccess::class)->grant($this->r);

    $this->get(route('manage.dashboard', $this->r->number))->assertOk()
        ->assertSee('Use another card for the deposit')->assertSee(route('manage.deposit-card', $this->r->number), false);
});

it('lets staff email the deposit card link from the workspace and logs it', function () {
    $this->actingAs(counterStaff());

    Livewire::test(ReservationWorkspace::class, ['number' => $this->r->number])
        ->assertSee('Send deposit card link')
        ->call('sendDepositCardLink')->assertNotified('Deposit card link sent to jordan-a-reyes@example.com');

    Mail::assertSent(BookingEmail::class, fn (BookingEmail $m) => $m->kind === EmailKind::DepositCardLink && $m->hasTo('jordan-a-reyes@example.com')
        && str_contains((string) $m->message->buttonUrl, '/my-booking/DRC-10458/open') && str_contains((string) $m->message->buttonUrl, 'to=deposit-card'));
    expect(Activity::query()->where('subject_id', $this->r->id)->where('description', 'Deposit card link sent')->exists())->toBeTrue();
});

it('opens the deposit card page from the emailed link', function () {
    $url = app(ManageAccess::class)->link($this->r, 60, 'deposit-card');

    $this->get($url)->assertRedirect(route('manage.deposit-card', $this->r->number));
});

it('refuses a deposit card once the hold is placed or the trip is over', function () {
    app(Deposits::class)->place($this->r, counterStaff());

    expect(fn () => $this->cards->start($this->r->fresh()))->toThrow(ValidationException::class, 'The deposit hold is already on a card.');
});
