{{-- Figma 334:1057 "02 Booking dashboard" (mobile 337:841). Every action is one click away and comes back here. --}}
@php
    use App\Domain\Deposits\DepositStatus;
    use App\Domain\Drivers\DriverStatus;
    use App\Domain\Reservations\ReservationStatus;
    use App\Support\LocalTime;
    use App\Support\Money;
    $class = $r->vehicleClass;
    $model = trim(\Illuminate\Support\Str::after($class->name, (string) $class->make)) ?: $class->name;
    $where = fn ($loc, $address, $zip) => $loc?->name ?? trim(($address ? $address.', ' : '').'ZIP '.$zip);
    $status = match ($r->status) {
        ReservationStatus::PendingPayment => ['Awaiting payment', 'warning'],
        ReservationStatus::Confirmed => ['Confirmed', 'success'],
        ReservationStatus::CheckedOut => ['On your trip', 'success'],
        ReservationStatus::Returned, ReservationStatus::Closed => ['Trip complete', 'neutral'],
        ReservationStatus::Cancelled => ['Cancelled', 'error'],
        ReservationStatus::NoShow => ['No-show', 'error'],
    };
    $tone = fn (string $t) => match ($t) {
        'success' => 'bg-success-bg text-success',
        'warning' => 'bg-warning-bg text-warning',
        'error' => 'bg-error-bg text-error',
        'info' => 'bg-info-bg text-info',
        default => 'bg-subtle text-ink-secondary',
    };
    $box = 'flex flex-col gap-4 rounded-[28px] bg-surface p-5 shadow-sm lg:p-6';
    $icon = 'flex size-9 shrink-0 items-center justify-center rounded-full bg-brand-soft text-gulf-deep';
    $row = 'flex items-center gap-3 border-t border-border pt-4 first:border-0 first:pt-0';
    $outline = 'drc-press inline-flex h-11 shrink-0 items-center gap-2 rounded-full border-[1.5px] border-border-strong px-5 text-button-m font-semibold text-ink hover:bg-subtle';
    $needsPhoto = $drivers->first(fn ($d) => in_array($d->status, [DriverStatus::NeedsPhoto, DriverStatus::Expired], true));
    $perDay = is_int($driverFee) ? Money::format($driverFee).($driverPer === 'trip' ? ' per trip' : ' per day') : 'Price on request';
    $depositStep = match (true) {
        $deposit === null || $deposit->status === DepositStatus::Scheduled => 1,
        $deposit->status->isOpen() || $deposit->status === DepositStatus::NeedsAction => 2,
        default => 3,
    };
    $actions = array_values(array_filter([
        $balance > 0 && in_array($r->status, [ReservationStatus::PendingPayment, ReservationStatus::Confirmed], true) ? ['receipt', 'Pay the balance', Money::format($balance).' · paying in full confirms your booking', route('manage.pay', $r->number), 'todo'] : null,
        ['receipt', 'Receipts', 'Your payments and refunds', '#payments', true],
        $canChange && $r->status === ReservationStatus::Confirmed ? ['calendar', 'Change dates', 'Re-checks price and availability', route('manage.dates', $r->number), true] : null,
        $canChange ? ['clock', 'Extend rental', 'Add days to your trip', route('manage.dates', ['number' => $r->number, 'extend' => 1]), true] : null,
        $canChange ? ['plus', 'Add extras', 'Seats, beach gear and more', route('manage.add', ['number' => $r->number, 'only' => 'extras']), true] : null,
        $canChange ? ['user', 'Add a driver', $perDay, route('manage.add', $r->number), true] : null,
        $drivers->isEmpty() && in_array($r->status, [ReservationStatus::PendingPayment, ReservationStatus::Confirmed], true) ? ['upload', 'Send your license', 'License and insurance card, checked by our team', route('manage.license', $r->number), 'todo'] : null,
        $needsPhoto ? ['upload', 'Upload license photo', \Illuminate\Support\Str::before($needsPhoto->name, ' ').($needsPhoto->status === DriverStatus::Expired ? '’s document ends before the trip' : '’s photo needs replacing'), route('manage.photo', [$r->number, $needsPhoto->public_id]), 'todo'] : null,
        ($deposit === null || in_array($deposit->status, [DepositStatus::Scheduled, DepositStatus::Failed, DepositStatus::Expired], true)) && in_array($r->status, [ReservationStatus::PendingPayment, ReservationStatus::Confirmed], true)
            ? ['receipt', 'Use another card for the deposit', $r->deposit_card_last4 ? 'Deposit hold goes on '.ucfirst((string) $r->deposit_card_brand).' ending '.$r->deposit_card_last4 : 'The refundable hold placed at pickup', route('manage.deposit-card', $r->number), true] : null,
        $agreementUrl ? ['sign', 'Sign agreement online', 'Or sign at pickup', $agreementUrl, true] : null,
        $cancel->blocked === null ? ['close', 'Cancel booking', null, route('manage.cancel', $r->number), false] : null,
    ]));
    // Things the renter still has to do come first, in red (owner, Dec 10).
    usort($actions, fn ($a, $b) => ($b[4] === 'todo') <=> ($a[4] === 'todo'));
@endphp
<div class="mx-auto flex max-w-[1280px] flex-col gap-6 lg:gap-8">
    <header class="drc-step-in flex flex-col gap-2">
        <div class="flex flex-wrap items-center gap-2.5">
            <p class="text-body-m font-medium text-ink-secondary">Booking {{ $r->number }}</p>
            <span class="flex items-center gap-1.5 rounded-full px-3 py-1 text-caption font-medium {{ $tone($status[1]) }}">@if ($status[1] === 'success')<x-site-check class="size-3.5" aria-hidden="true" />@endif{{ $status[0] }}</span>
        </div>
        <h1 class="text-[32px] font-semibold leading-9 tracking-[-0.03em] text-ink lg:text-[40px] lg:leading-[48px]">Your {{ $model }} trip, {{ LocalTime::format($r->pickup_at, 'M j') }} to {{ LocalTime::format($r->return_at, 'M j') }}</h1>
        @if ($r->status !== ReservationStatus::Cancelled)
            @if ($balance <= 0)
                <p class="flex items-center gap-2 text-body-m font-medium text-success"><x-site-check class="size-4" aria-hidden="true" />Paid in full</p>
            @else
                <p class="flex items-center gap-2 text-body-m font-medium text-warning"><x-site-info class="size-4" aria-hidden="true" />{{ Money::format($balance) }} to pay</p>
            @endif
        @endif
    </header>

    @if (in_array($r->status, [ReservationStatus::Confirmed, ReservationStatus::PendingPayment], true) && $r->pickup_at->isFuture())
        <x-site::beach-countdown :pickup="$r->pickup_at" />
    @endif

    @if (session('manage.notice'))
        <div class="drc-step-in flex gap-3 rounded-2xl bg-success-bg px-4 py-3.5" role="status">
            <x-site-check class="mt-0.5 size-5 shrink-0 text-success" aria-hidden="true" />
            <p class="text-body-s font-medium text-ink">{{ session('manage.notice') }}</p>
        </div>
    @endif
    @if ($pending)
        <div class="flex gap-3 rounded-2xl bg-info-bg px-4 py-3.5" role="status">
            <x-site-info class="mt-0.5 size-5 shrink-0 text-info" aria-hidden="true" />
            <p class="text-body-s text-ink"><span class="block font-medium text-info">Change request sent</span>Our team confirms it by email. Until then, your booking stays as below.</p>
        </div>
    @endif
    @if ($r->status === ReservationStatus::Cancelled)
        <div class="flex gap-3 rounded-2xl bg-error-bg px-4 py-3.5" role="status">
            <x-site-info class="mt-0.5 size-5 shrink-0 text-error" aria-hidden="true" />
            <p class="text-body-s text-ink"><span class="block font-medium text-error">This booking is cancelled</span>Cancelled {{ $r->cancelled_at ? LocalTime::format($r->cancelled_at, 'M j, Y') : '' }}. Any refund is listed under Payments.</p>
        </div>
    @endif

    <div class="grid grid-cols-[minmax(0,1fr)] items-start gap-6 lg:grid-cols-[minmax(0,1fr)_400px] lg:gap-8">
        <div class="flex flex-col gap-6">
            {{-- Trip --}}
            <section class="{{ $box }}" aria-labelledby="m-trip">
                <div class="flex items-center justify-between gap-3">
                    <h2 id="m-trip" class="text-h3 font-semibold text-ink">Trip</h2>
                    @if ($canChange && $r->status === ReservationStatus::Confirmed)<a href="{{ route('manage.dates', $r->number) }}" class="{{ $outline }}">Change dates</a>@endif
                </div>
                <div class="flex items-center gap-4">
                    <div class="h-16 w-24 shrink-0 overflow-hidden rounded-2xl bg-[#eff8f6] sm:h-20 sm:w-[124px]">
                        @if ($class->imageUrl())<img src="{{ $class->imageUrl() }}" alt="" class="size-full object-cover">@endif
                    </div>
                    <div class="flex min-w-0 flex-col gap-1">
                        <p class="text-eyebrow font-semibold uppercase tracking-[0.12em] text-gulf-deep">{{ $class->category->singular() }}</p>
                        <p class="flex min-w-0 items-center gap-2 text-h4 font-semibold text-ink">@if ($class->makeLogoUrl())<img src="{{ $class->makeLogoUrl() }}" alt="" class="h-[16px] w-auto max-w-[56px] shrink-0 object-contain">@endif<span class="min-w-0 truncate">{{ $class->displayName() }}</span></p>
                        <p class="text-caption text-ink-secondary">{{ collect([$class->seats ? $class->seats.' seats' : null, $class->doors ? $class->doors.' doors' : null, $class->fuel_type])->filter()->join(' · ') }}</p>
                    </div>
                </div>
                <ul class="flex flex-col gap-4 border-t border-border pt-4">
                    <li class="flex items-center gap-3"><span class="{{ $icon }}"><x-site-calendar class="size-4" aria-hidden="true" /></span><div><p class="text-body-m font-medium text-ink">{{ LocalTime::format($r->pickup_at, 'D, M j · g:i A') }}</p><p class="text-caption text-ink-secondary">Pickup · {{ $where($r->pickupLocation, $r->pickup_address, $r->pickup_zip) }}</p></div></li>
                    <li class="flex items-center gap-3 border-t border-border pt-4"><span class="{{ $icon }}"><x-site-calendar class="size-4" aria-hidden="true" /></span><div class="flex-1"><p class="text-body-m font-medium text-ink">{{ LocalTime::format($r->return_at, 'D, M j · g:i A') }}</p><p class="text-caption text-ink-secondary">Return · {{ $where($r->returnLocation, $r->return_address, $r->return_zip) }} · {{ $r->days }} {{ str('day')->plural($r->days) }}</p></div>
                        @if ($canChange)<a href="{{ route('manage.dates', ['number' => $r->number, 'extend' => 1]) }}" class="rounded-md px-2 py-1 text-button-m font-semibold text-gulf-deep hover:underline">Extend</a>@endif
                    </li>
                </ul>
            </section>

            {{-- Airport self-service pickup (spec §15): where the car and keys are, once staff parked it --}}
            @if ($handoff && $r->status === ReservationStatus::Confirmed)
                <section class="{{ $box }}" aria-labelledby="m-handoff">
                    <div class="flex items-center gap-3"><span class="{{ $icon }}"><x-site-airport class="size-4" aria-hidden="true" /></span><h2 id="m-handoff" class="text-h4 font-semibold text-ink">Your car is at the airport</h2></div>
                    <p class="text-body-m text-ink-secondary">Welcome to Destin! Everything is ready. Find the car, take the keys and enjoy your vacation.</p>
                    <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2 text-body-m">
                        <dt class="text-ink-secondary">Parking</dt><dd class="font-medium text-ink">{{ $handoff->parking }}</dd>
                        @if ($handoff->color)<dt class="text-ink-secondary">Color</dt><dd class="font-medium text-ink">{{ $handoff->color }}</dd>@endif
                        @if ($r->vehicle?->plate)<dt class="text-ink-secondary">Plate</dt><dd class="font-medium text-ink">{{ $r->vehicle->plate_state }} {{ $r->vehicle->plate }}</dd>@endif
                        <dt class="text-ink-secondary">Keys</dt><dd class="font-medium text-ink">{{ $handoff->key_spot }}</dd>
                        @if ($handoff->key_code)<dt class="text-ink-secondary">Code</dt><dd class="font-medium text-ink">{{ $handoff->key_code }}</dd>@endif
                    </dl>
                </section>
            @endif

            {{-- Airport self-service return (spec §15) --}}
            @if ($airportReturn && $r->status === ReservationStatus::CheckedOut)
                <section class="{{ $box }}" aria-labelledby="m-dropoff">
                    <div class="flex items-center gap-3"><span class="{{ $icon }}"><x-site-airport class="size-4" aria-hidden="true" /></span><h2 id="m-dropoff" class="text-h4 font-semibold text-ink">Returning at the airport</h2></div>
                    @if ($r->dropped_off_at)
                        <p class="flex items-center gap-2 text-body-m font-medium text-success"><x-site-check class="size-4" aria-hidden="true" />Car dropped off {{ LocalTime::format($r->dropped_off_at, 'M j · g:i A') }}. We check it, then release your deposit hold.</p>
                    @else
                        <p class="text-body-m text-ink-secondary">Park where your drop-off email says, leave the keys, then tap the button. You can tap it from 24 hours before your return.</p>
                        @if ($canDropOff)
                            <x-site::button wire:click="droppedOff" wire:confirm="Is the car parked and the keys left where the email says?" icon="check" class="w-fit">Car dropped off</x-site::button>
                        @endif
                    @endif
                </section>
            @endif

            {{-- Drivers --}}
            <section class="{{ $box }}" aria-labelledby="m-drivers">
                <div class="flex items-center justify-between gap-3">
                    <h2 id="m-drivers" class="text-h3 font-semibold text-ink">Drivers</h2>
                    @if ($canChange)<a href="{{ route('manage.add', $r->number) }}" class="{{ $outline }}">Add a driver</a>@endif
                </div>
                <ul class="flex flex-col gap-4">
                    @foreach ($drivers as $d)
                        @php
                            $badge = match ($d->status) {
                                DriverStatus::Approved => ['License approved', 'success'],
                                DriverStatus::Pending, DriverStatus::Draft => ['License check pending', 'info'],
                                DriverStatus::NeedsPhoto => ['Needs a new photo', 'warning'],
                                DriverStatus::Expired => ['Expired · send a new one', 'warning'],
                                DriverStatus::Rejected => ['Not approved · call us', 'error'],
                            };
                        @endphp
                        <li class="{{ $row }} flex-wrap">
                            <span class="{{ $icon }}"><x-site-user class="size-4" aria-hidden="true" /></span>
                            <div class="min-w-[150px] flex-1"><p class="text-body-m font-medium text-ink">{{ $d->name }}</p><p class="text-caption text-ink-secondary">{{ $d->pivot->role === 'main' ? 'Main renter' : 'Additional driver' }}{{ $d->license_state ? ' · '.\Illuminate\Support\Str::before($d->license_state, ',').' license' : '' }}</p></div>
                            <span class="flex items-center gap-1.5 rounded-full px-3 py-1 text-caption font-medium max-sm:ml-12 {{ $tone($badge[1]) }}">@if ($badge[1] === 'success')<x-site-check class="size-3.5" aria-hidden="true" />@elseif ($badge[1] === 'warning')<x-site-clock class="size-3.5" aria-hidden="true" />@endif{{ $badge[0] }}</span>
                            @if (in_array($d->status, [DriverStatus::NeedsPhoto, DriverStatus::Expired], true))
                                <a href="{{ route('manage.photo', [$r->number, $d->public_id]) }}" class="{{ $outline }} max-sm:ml-12">Upload photo<x-site-arrow-right class="size-4" aria-hidden="true" /></a>
                            @endif
                        </li>
                    @endforeach
                    @if ($drivers->isEmpty() && in_array($r->status, [ReservationStatus::PendingPayment, ReservationStatus::Confirmed], true))
                        <li class="flex flex-wrap items-center gap-3 rounded-2xl border-[1.5px] border-error bg-error-bg p-4">
                            <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-error text-white"><x-site-upload class="size-4" aria-hidden="true" /></span>
                            <p class="min-w-0 flex-1 text-body-m font-medium text-error">We still need the driver’s license and insurance card. Staff check them by hand before pickup.</p>
                            <a href="{{ route('manage.license', $r->number) }}" class="drc-press inline-flex h-11 shrink-0 items-center gap-2 rounded-full bg-error px-5 text-button-m font-semibold text-white hover:opacity-90">Send your license<x-site-arrow-right class="size-4" aria-hidden="true" /></a>
                        </li>
                    @endif
                </ul>
            </section>

            {{-- Extras --}}
            <section class="{{ $box }}" aria-labelledby="m-extras">
                <div class="flex items-center justify-between gap-3">
                    <h2 id="m-extras" class="text-h3 font-semibold text-ink">Extras</h2>
                    @if ($canChange)<a href="{{ route('manage.add', ['number' => $r->number, 'only' => 'extras']) }}" class="{{ $outline }}">Add extras</a>@endif
                </div>
                @if ($extras->isEmpty())
                    <p class="text-body-m text-ink-secondary">No extras on this trip.</p>
                @else
                    <ul class="flex flex-col gap-4">
                        @foreach ($extras as $x)
                            <li class="{{ $row }}">
                                <span class="{{ $icon }}">@include('livewire.booking.parts.addon-icon', ['icon' => $x->addon->icon, 'class' => 'size-4'])</span>
                                <div><p class="text-body-m font-medium text-ink">{{ $x->addon->name }} × {{ $x->quantity }}</p><p class="text-caption text-ink-secondary">{{ $addonPricing === 'per_trip' ? 'Whole trip' : $r->days.' '.str('day')->plural($r->days) }} · {{ Money::format($x->amount_cents) }}</p></div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            {{-- Payments --}}
            <section id="payments" class="{{ $box }} scroll-mt-6" aria-labelledby="m-payments">
                <h2 id="m-payments" class="text-h3 font-semibold text-ink">Payments</h2>
                @if ($history->isNotEmpty())
                    <ul class="flex flex-col gap-4">
                        @foreach ($history as $h)
                            <li class="{{ $row }}">
                                <span class="{{ $icon }}"><x-dynamic-component :component="'site-'.$h['icon']" class="size-4" aria-hidden="true" /></span>
                                <div class="min-w-0 flex-1"><p class="text-body-m font-medium text-ink">{{ $h['title'] }}</p><p class="text-caption text-ink-secondary">{{ $h['meta'] }}</p></div>
                                <p class="text-body-m font-medium tabular-nums {{ $h['cents'] < 0 ? 'text-success' : 'text-ink' }}">{{ $h['cents'] < 0 ? '−'.Money::format(-$h['cents']) : Money::format($h['cents']) }}</p>
                            </li>
                        @endforeach
                    </ul>
                @endif
                <div @class(['flex items-center justify-between rounded-2xl px-4 py-3.5', 'bg-warning-bg' => $balance > 0, 'bg-success-bg' => $balance <= 0])>
                    <p class="text-body-m font-medium text-ink">{{ $balance > 0 ? 'Still to pay' : 'Paid in full' }}</p>
                    <p class="text-h3 font-semibold tabular-nums text-ink">{{ Money::format(max(0, $balance)) }} to pay</p>
                </div>
                @if ($balance > 0)
                    <a href="{{ route('manage.pay', $r->number) }}" class="drc-press inline-flex h-11 w-fit items-center gap-2 rounded-full bg-error px-5 text-button-m font-semibold text-white hover:opacity-90">Pay {{ Money::format($balance) }}<x-site-arrow-right class="size-4" aria-hidden="true" /></a>
                @endif
            </section>

            {{-- Security deposit --}}
            @if ($r->status !== ReservationStatus::Cancelled)
                <section class="{{ $box }}" aria-labelledby="m-deposit">
                    <h2 id="m-deposit" class="text-h3 font-semibold text-ink">Security deposit</h2>
                    <ol class="flex items-center gap-3" aria-label="Deposit hold">
                        @foreach (['Scheduled', 'Held at pickup', 'Released'] as $i => $label)
                            @php $done = $i + 1 <= $depositStep; @endphp
                            @if ($i > 0)<li class="h-px flex-1 {{ $done ? 'bg-gulf' : 'bg-border' }}" aria-hidden="true"></li>@endif
                            <li class="flex flex-col items-center gap-1 text-center text-label-s font-medium sm:flex-row sm:gap-2 {{ $done ? 'text-ink' : 'text-ink-secondary' }}" @if ($i + 1 === $depositStep) aria-current="step" @endif>
                                <span class="flex size-6 items-center justify-center rounded-full {{ $done ? 'bg-gulf text-ink' : 'bg-subtle' }}">@if ($done)<x-site-check class="size-3.5" aria-hidden="true" />@endif</span>{{ $label }}
                            </li>
                        @endforeach
                    </ol>
                    <p class="text-body-s text-ink-secondary">
                        @if ($deposit && $deposit->status->isOpen())
                            A refundable hold of {{ Money::format($deposit->amount_cents) }} is on {{ $deposit->card()?->label() ?? 'your card' }}. It is released after the car is checked.
                        @elseif ($deposit && $deposit->status === DepositStatus::Released)
                            Your hold of {{ Money::format($deposit->amount_cents) }} was released{{ $deposit->settled_at ? ' on '.LocalTime::format($deposit->settled_at, 'M j') : '' }}. Your bank may take a few days to show it.
                        @else
                            A refundable hold{{ $depositCents ? ' of '.Money::format($depositCents) : '' }} goes on your card at pickup and is released after the car is checked.
                        @endif
                    </p>
                    @if ($depositCents === null)<x-policy-label variant="price_tbc" />@endif
                </section>
            @endif
        </div>

        <aside class="flex flex-col gap-6 lg:sticky lg:top-6">
            @if ($actions !== [])
                <nav class="{{ $box }}" aria-labelledby="m-manage">
                    <h2 id="m-manage" class="text-h4 font-semibold text-ink">Manage your booking</h2>
                    <ul class="-mx-2 flex flex-col">
                        @foreach ($actions as [$ic, $title, $sub, $href, $calm])
                            @php $todo = $calm === "todo"; @endphp
                            <li @class(['mb-1' => $todo])><a href="{{ $href }}" @class(['group flex items-center gap-3 rounded-2xl px-2 py-2.5 transition-colors duration-quick', 'border-[1.5px] border-error bg-error-bg hover:bg-error-bg/70' => $todo, 'hover:bg-subtle' => ! $todo])>
                                <span class="flex size-9 shrink-0 items-center justify-center rounded-full {{ $todo ? 'bg-error text-white' : ($calm ? 'bg-brand-soft text-gulf-deep' : 'bg-error-bg text-error') }}"><x-dynamic-component :component="'site-'.$ic" class="size-4" aria-hidden="true" /></span>
                                <span class="flex min-w-0 flex-1 flex-col"><span class="flex flex-wrap items-center gap-2 text-body-m font-medium {{ $calm && ! $todo ? 'text-ink' : 'text-error' }}">{{ $title }}@if ($todo)<span class="rounded-full bg-error px-2 py-0.5 text-caption font-semibold text-white">Needed before pickup</span>@endif</span>@if ($sub)<span class="text-caption {{ $todo ? 'text-error' : 'text-ink-secondary' }}">{{ $sub }}</span>@endif</span>
                                <x-site-chevron-right class="size-5 text-ink-secondary transition-transform duration-quick group-hover:translate-x-0.5" aria-hidden="true" />
                            </a></li>
                        @endforeach
                    </ul>
                </nav>
            @endif

            <section class="{{ $box }}" aria-labelledby="m-docs">
                <h2 id="m-docs" class="text-h4 font-semibold text-ink">Documents</h2>
                <ul class="flex flex-col gap-4">
                    @foreach ($documents as $kind)
                        <li class="flex items-center gap-3">
                            <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-subtle text-ink-secondary"><x-site-file class="size-4" aria-hidden="true" /></span>
                            <p class="flex-1 text-body-m font-medium text-ink">{{ $kind->title() }}</p>
                            <a href="{{ route('manage.document', ['number' => $r->number, 'kind' => $kind->value, 'download' => 1]) }}" class="text-label-m font-semibold text-gulf-deep hover:underline">Download<span class="sr-only"> {{ $kind->title() }} (PDF)</span></a>
                        </li>
                    @endforeach
                    @unless ($agreement?->isSigned())
                    <li class="flex items-center gap-3">
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-subtle text-ink-secondary"><x-site-file class="size-4" aria-hidden="true" /></span>
                        <div class="flex-1"><p class="text-body-m font-medium text-ink">Rental agreement</p><p class="text-caption text-ink-secondary">{{ $agreement?->isSigned() ? 'Signed '.LocalTime::format($agreement->renter_signed_at ?? $agreement->clerk_signed_at ?? $agreement->updated_at, 'M j, Y') : ($agreementUrl ? 'Not signed yet' : 'Signs at pickup') }}</p></div>
                        @if ($agreementUrl)<a href="{{ $agreementUrl }}" class="text-label-m font-semibold text-gulf-deep hover:underline">Sign</a>@endif
                    </li>
                    @endunless
                </ul>
            </section>

            @if ($business->phone())
                <a href="tel:{{ $business->phoneE164() }}" class="drc-press flex items-center gap-3 rounded-[24px] bg-deepest p-4 text-white">
                    <span class="flex size-11 shrink-0 items-center justify-center rounded-full bg-gulf text-ink"><x-site-phone class="size-5" aria-hidden="true" /></span>
                    <span class="flex flex-col"><span class="text-body-m font-medium">Questions? Call anytime</span><span class="text-caption text-on-deep-soft">{{ $business->phone() }}{{ $business->email() ? ' · '.$business->email() : '' }}</span></span>
                </a>
            @endif
        </aside>
    </div>
</div>
