{{-- Figma A05 tabs past Overview: each linked record, one click from the booking (and each links back). --}}
@php
    use App\Domain\Inspections\InspectionStatus;
    use App\Filament\Pages\Agreements;
    use App\Filament\Pages\DriverApproval;
    use App\Filament\Pages\InspectionWizard;
    use App\Filament\Pages\ReturnCompare;
    use App\Support\LocalTime;
    use App\Support\Money;
    $item = 'flex flex-wrap items-center gap-3 border-b border-border py-3 last:border-0';
    $link = 'text-label-m font-medium text-gulf-deep hover:underline';
    $titles = App\Filament\Pages\ReservationWorkspace::TABS;
@endphp
<section class="drc-card p-5 lg:p-6" aria-labelledby="rec-h">
    <h2 id="rec-h" class="mb-2 text-h4 font-semibold text-ink">{{ $titles[$tab] ?? '' }}</h2>
    <ul>
        @switch($tab)
            @case('vehicle')
                <li class="{{ $item }}">
                    @if ($r->vehicle && $r->vehicle->vehicle_class_id !== $r->vehicle_class_id)
                        <span class="flex-1 text-admin-body text-ink">Booked {{ $r->vehicleClass->displayName() }} · given a similar car: {{ $r->vehicle->label() }}<span class="block text-label-s text-ink-secondary">No car of the booked class was free. Price stays as booked.</span></span>
                    @else
                        <span class="flex-1 text-admin-body text-ink">{{ $r->vehicle?->label() ?? $r->vehicleClass->displayName().' · no car assigned yet (assigned at pickup)' }}</span>
                    @endif
                    @if ($r->vehicle)<a class="{{ $link }}" href="{{ route('filament.admin.resources.vehicles.view', $r->vehicle_id) }}">Open car</a>@endif
                </li>
                {{-- Owner, Dec 10: assign (or swap) the car here when it is free for these dates; same checks as the Calendar. --}}
                @if (in_array($r->status, [\App\Domain\Reservations\ReservationStatus::PendingPayment, \App\Domain\Reservations\ReservationStatus::Confirmed], true) && auth()->user()->can('reservations.edit'))
                    @php $free = $this->freeCars(); @endphp
                    <li class="{{ $item }}">
                        <form wire:submit="assignVehicle" class="flex flex-1 flex-wrap items-end gap-2">
                            <label class="flex min-w-[220px] flex-1 flex-col gap-1 text-label-s font-medium text-ink">{{ $r->vehicle ? 'Change the car' : 'Assign a car' }}
                                <select wire:model="assignVehicleId" class="h-10 rounded-lg border border-border bg-surface px-3 text-label-m text-ink" @error('assignVehicleId') aria-invalid="true" aria-describedby="assign-err" @enderror @disabled($free->isEmpty())>
                                    <option value="">{{ $free->isEmpty() ? 'No other '.$r->vehicleClass->displayName().' is free for these dates' : 'Choose a free car' }}</option>
                                    @foreach ($free as $v)<option value="{{ $v->id }}">{{ $v->label() }}</option>@endforeach
                                </select>
                            </label>
                            <button type="submit" class="h-10 rounded-full border-[1.5px] border-border-strong bg-surface px-4 text-label-m font-medium text-ink hover:bg-subtle" @disabled($free->isEmpty())>Assign</button>
                        </form>
                        @error('assignVehicleId')<p id="assign-err" class="w-full text-label-s font-medium text-error" role="alert">{{ $message }}</p>@enderror
                    </li>
                @endif
                @break
            @case('drivers')
                @forelse ($r->drivers()->get() as $d)
                    <li class="{{ $item }}">
                        <span class="flex-1 text-admin-body text-ink">{{ $d->name }} · {{ $d->pivot->role === 'main' ? 'Main driver' : 'Additional driver' }}</span>
                        <x-status-badge :tone="$d->status->value === 'approved' ? 'success' : 'warning'" :label="$d->status->label()" />
                        @if (in_array($d->status->value, ['pending', 'needs_photo'], true))<a class="{{ $link }}" href="{{ DriverApproval::getUrl(['driver' => $d->id]) }}">Review</a>@endif
                        @can('drivers.view')
                            @if ($this->idDriver === $d->id)
                                <button type="button" class="{{ $link }}" wire:click="hideIdDetails">Hide ID details</button>
                            @else
                                <button type="button" class="{{ $link }}" wire:click="showIdDetails({{ $d->id }})">Show ID details<span class="sr-only"> for {{ $d->name }}</span></button>
                            @endif
                        @endcan
                    </li>
                    @if ($this->idDriver === $d->id)
                        @php
                            $keepDays = app(App\Domain\Settings\Policy::class)->get('drivers.license_retention_days');
                            $photos = ['license' => 'License photo', 'insurance' => 'Insurance card photo'];
                        @endphp
                        <li class="flex flex-col gap-3 rounded-2xl bg-subtle px-4 py-4" aria-label="ID details for {{ $d->name }}">
                            <dl class="grid gap-x-6 gap-y-2 text-admin-body sm:grid-cols-[160px_1fr]">
                                @foreach ([
                                    'Full name' => $d->name,
                                    'Date of birth' => $d->dob.' · age '.$d->age(),
                                    'Home address' => $d->homeAddress() ?? 'Not given',
                                    'Phone / email' => collect([$d->phone ? $d->phoneDisplay() : null, $d->email])->filter()->join(' · ') ?: 'On the customer',
                                    'License number' => $d->license_number,
                                    'Issued by' => $d->license_state,
                                    'License issued' => $d->license_issued?->format('M j, Y') ?? 'Not given',
                                    'License expires' => $d->license_expires->format('M j, Y'),
                                    'Insurance company' => $d->insurer ?: 'Not given',
                                    'Policy number' => $d->policy_number ?: 'Not given',
                                    'Insurance ends' => $d->insurance_expires?->format('M j, Y') ?? 'Not recorded',
                                ] as $label => $value)
                                    <dt class="text-ink-secondary">{{ $label }}</dt><dd class="font-medium text-ink">{{ $value }}</dd>
                                @endforeach
                            </dl>
                            <div class="flex flex-wrap gap-3">
                                @foreach ($photos as $kind => $label)
                                    @php($img = $d->image($kind))
                                    @if ($img)
                                        <a class="{{ $link }}" href="{{ $this->licensePhotoUrl($img) }}" target="_blank" rel="noopener">View {{ strtolower($label) }}</a>
                                    @else
                                        <span class="text-label-s text-ink-secondary">{{ $label }} deleted{{ is_int($keepDays) ? ' ('.$keepDays.' days after the trip, rule 21)' : '' }} or never sent</span>
                                    @endif
                                @endforeach
                            </div>
                            <p class="text-label-s text-ink-secondary">Shown for an incident, ticket or claim. This view is logged; photo views are logged too.</p>
                        </li>
                    @endif
                @empty
                    <li class="flex flex-col gap-4 py-3">
                        <p class="text-admin-body text-ink-secondary">No driver yet. The renter can send the license and insurance card from Manage My Booking, or add them here at the counter.</p>
                        @can('reservations.edit')
                            @php($in = 'h-10 rounded-lg border border-border bg-surface px-3 text-label-m text-ink')
                            @php($lab = 'flex flex-col gap-1 text-label-s font-medium text-ink')
                            <form wire:submit="addMainDriver" class="flex flex-col gap-4 rounded-2xl bg-subtle p-4" aria-labelledby="intake-title">
                                <h3 id="intake-title" class="text-h5 font-semibold text-ink">Add the renter’s license</h3>
                                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                    @foreach ([
                                        'name' => ['Legal name', 'text'], 'dob' => ['Date of birth', 'date'], 'licenseName' => ['Name on the license', 'text'],
                                        'number' => ['License number', 'text'], 'state' => ['State or country', 'select'], 'expires' => ['License expires', 'date'],
                                        'address' => ['Street address', 'text'], 'city' => ['City', 'text'], 'homeState' => ['Home state or country', 'select'], 'zip' => ['ZIP code', 'text'],
                                        'insurer' => ['Insurance company', 'text'], 'policy' => ['Policy number', 'text'],
                                        'insured' => ['Name on the policy', 'text'], 'insuranceExpires' => ['Policy ends', 'date'],
                                    ] as $key => [$text, $type])
                                        <label class="{{ $lab }}">{{ $text }}
                                            @if ($type === 'select')
                                                <select wire:model="intake.{{ $key }}" class="{{ $in }}" @error('intake.'.$key) aria-invalid="true" aria-describedby="intake-{{ $key }}-err" @enderror>
                                                    <option value="">Choose…</option>
                                                    @foreach (App\Domain\Drivers\MainDriverIntake::stateOptions() as $opt)
                                                        <option>{{ $opt }}</option>
                                                    @endforeach
                                                </select>
                                            @else
                                                <input type="{{ $type }}" wire:model="intake.{{ $key }}" class="{{ $in }}" autocomplete="off" @if ($key === 'number') autocapitalize="characters" @endif @error('intake.'.$key) aria-invalid="true" aria-describedby="intake-{{ $key }}-err" @enderror>
                                            @endif
                                            @error('intake.'.$key)<span id="intake-{{ $key }}-err" class="text-label-s text-error" role="alert">{{ $message }}</span>@enderror
                                        </label>
                                    @endforeach
                                </div>
                                <div class="grid gap-3 sm:grid-cols-2">
                                    @foreach (['intakeLicense' => 'Photo of the driver’s license', 'intakeInsurance' => 'Photo of the insurance card'] as $model => $text)
                                        <label class="{{ $lab }}">{{ $text }}
                                            <input type="file" accept="image/jpeg,image/png" capture="environment" wire:model="{{ $model }}" class="text-label-m text-ink file:mr-3 file:rounded-full file:border-0 file:bg-surface file:px-4 file:py-2 file:text-label-m file:font-medium">
                                            <span wire:loading wire:target="{{ $model }}" class="text-label-s text-ink-secondary">Uploading…</span>
                                            @error($model)<span class="text-label-s text-error" role="alert">{{ $message }}</span>@enderror
                                        </label>
                                    @endforeach
                                </div>
                                @error('intake')<p class="text-label-s text-error" role="alert">{{ $message }}</p>@enderror
                                <p class="text-label-s text-ink-secondary">Take the photos with the iPad camera or choose a file. They are converted to WebP and stored encrypted; the driver then waits for the usual check in Driver approval.</p>
                                <button type="submit" wire:loading.attr="disabled" class="h-10 w-fit rounded-full bg-ink px-5 text-label-m font-semibold text-white hover:opacity-90">Add license</button>
                            </form>
                        @endcan
                    </li>
                @endforelse
                @break
            @case('extras')
                @forelse ($r->addons()->with('addon')->get() as $a)
                    <li class="{{ $item }}"><span class="flex-1 text-admin-body text-ink">{{ $a->addon->name }} × {{ $a->quantity }}</span><span class="tabular-nums">{{ Money::format($a->amount_cents) }}</span></li>
                @empty
                    <li class="py-3 text-admin-body text-ink-secondary">No extras.</li>
                @endforelse
                @break
            @case('deposit')
                @forelse ($r->deposits()->orderBy('id')->get() as $d)
                    <li class="{{ $item }}">
                        <span class="flex-1 text-admin-body text-ink">Hold {{ Money::format($d->amount_cents) }}{{ $d->kept_cents > 0 ? ' · kept '.Money::format($d->kept_cents) : '' }}</span>
                        <x-status-badge tone="neutral" :label="$d->status->label()" />
                        <a class="{{ $link }}" href="{{ App\Filament\Pages\PaymentsDeposits::getUrl(['tab' => 'deposits']) }}">Deposits</a>
                    </li>
                @empty
                    <li class="py-3 text-admin-body text-ink-secondary">The deposit hold is placed at pickup.</li>
                @endforelse
                @break
            @case('delivery')
                @if ($r->pickup_address || $r->return_address)
                    @if ($r->pickup_address)<li class="{{ $item }}"><span class="text-admin-body text-ink">Deliver {{ LocalTime::format($r->pickup_at, 'M j, g:i A') }} · {{ $r->pickup_address }} {{ $r->pickup_zip }}</span></li>@endif
                    @if ($r->return_address)<li class="{{ $item }}"><span class="text-admin-body text-ink">Collect {{ LocalTime::format($r->return_at, 'M j, g:i A') }} · {{ $r->return_address }} {{ $r->return_zip }}</span></li>@endif
                @else
                    <li class="py-3 text-admin-body text-ink-secondary">No delivery: pickup and return at {{ $r->pickupLocation?->siteTitle() }}.</li>
                @endif
                @php($air = $this->airportHandoff())
                @if ($air['airport'])
                    <li class="flex flex-col gap-3 py-3">
                        <p class="text-admin-body font-semibold text-ink">Airport self-service pickup</p>
                        <ul class="flex flex-wrap gap-2" aria-label="Before the car can be delivered">
                            @foreach (['license' => 'License approved', 'signed' => 'Agreement signed online', 'paid' => 'Paid in full'] as $gate => $label)
                                <li><x-status-badge :tone="$air['gates'][$gate] ? 'success' : 'warning'" :label="$label.($air['gates'][$gate] ? '' : ' · Waiting')" /></li>
                            @endforeach
                        </ul>
                        @if ($air['record'])
                            <p class="text-admin-body text-ink">Parked: {{ $air['record']->parking }}{{ $air['record']->color ? ' · '.$air['record']->color : '' }} · keys: {{ $air['record']->key_spot }}{{ $air['record']->key_code ? ' · code saved' : '' }}</p>
                            <p class="text-label-s text-ink-secondary">Recorded {{ LocalTime::format($air['record']->recorded_at, 'M j, g:i A') }} by {{ $air['record']->recorder?->name }}</p>
                        @endif
                        @if (! in_array(false, $air['gates'], true) && $r->status === App\Domain\Reservations\ReservationStatus::Confirmed)
                            @can('reservations.edit')
                                <form wire:submit="recordHandoff" class="grid gap-3 sm:grid-cols-2">
                                    @foreach (['parking' => ['Parking spot', 'Short-term lot · row C, spot 14', true], 'color' => ['Car color', 'Silver', false], 'key_spot' => ['Where the keys are', 'Lockbox on the driver-side rear wheel', true], 'key_code' => ['Key code (optional)', '0000', false]] as $field => [$label, $placeholder, $req])
                                        <label class="flex flex-col gap-1 text-label-s font-medium text-ink">{{ $label }}
                                            <input type="text" wire:model="handoff.{{ $field }}" placeholder="{{ $placeholder }}" @required($req) autocomplete="off" class="rounded-lg border border-border bg-surface px-3 py-2 text-admin-body text-ink" @if ($field === 'key_code') inputmode="numeric" @endif>
                                            @error('handoff.'.$field)<span class="text-label-s text-danger">{{ $message }}</span>@enderror
                                        </label>
                                    @endforeach
                                    <p class="text-label-s text-ink-secondary sm:col-span-2">The code is stored encrypted and shown only to the renter in their welcome email and booking.</p>
                                    <button type="submit" class="w-fit rounded-full bg-ink px-4 py-2 text-button-m font-semibold text-white" wire:loading.attr="disabled">{{ $air['record'] ? 'Update (no new email)' : 'Save and send welcome email' }}</button>
                                </form>
                            @endcan
                        @endif
                    </li>
                @endif
                @break
            @case('inspections')
                @forelse ($r->inspections()->orderBy('id')->get() as $i)
                    <li class="{{ $item }}">
                        <span class="flex-1 text-admin-body text-ink">{{ ucfirst($i->kind->value) }} inspection · {{ $i->status === InspectionStatus::Completed ? 'done '.LocalTime::format($i->completed_at, 'M j, g:i A') : 'in progress' }}</span>
                        <a class="{{ $link }}" href="{{ InspectionWizard::getUrl(['inspection' => $i->id]) }}">Open</a>
                        @if ($i->kind->value === 'return' && $i->status === InspectionStatus::Completed)<a class="{{ $link }}" href="{{ ReturnCompare::getUrl(['inspection' => $i->id]) }}">Compare</a>@endif
                    </li>
                @empty
                    <li class="py-3 text-admin-body text-ink-secondary">No inspections yet.</li>
                @endforelse
                @break
            @case('agreements')
                @forelse ($r->agreements()->orderBy('id')->get() as $a)
                    <li class="{{ $item }}">
                        <span class="flex-1 text-admin-body text-ink">Rental agreement {{ $a->number }} · v{{ $a->version }}</span>
                        <x-status-badge :tone="$a->status->value === 'signed' ? 'success' : ($a->status->value === 'voided' ? 'neutral' : 'warning')" :label="ucfirst($a->status->value)" />
                        <a class="{{ $link }}" href="{{ Agreements::getUrl(['agreement' => $a->id]) }}">Open</a>
                    </li>
                @empty
                    <li class="py-3 text-admin-body text-ink-secondary">No agreement yet.</li>
                @endforelse
                @break
            @case('documents')
                @foreach ($this->documentRows() as $row)
                    <li class="{{ $item }}">
                        <span class="flex min-w-0 flex-1 flex-col">
                            <span class="text-admin-body font-medium text-ink">{{ $row['kind']->title() }}</span>
                            <span class="text-label-s text-ink-secondary">
                                @if ($row['latest'])
                                    {{ $row['latest']->number }} · v{{ $row['latest']->version }} · {{ LocalTime::format($row['latest']->created_at, 'M j, g:i A') }}{{ $row['versions'] > 1 ? ' · '.$row['versions'].' versions kept' : '' }}
                                @else
                                    Not issued yet
                                @endif
                            </span>
                        </span>
                        @if ($row['latest'])
                            <a class="{{ $link }}" href="{{ route('admin.document', $row['latest']) }}" target="_blank" rel="noopener">View<span class="sr-only"> {{ $row['kind']->title() }}</span></a>
                            <a class="{{ $link }}" href="{{ route('admin.document', ['document' => $row['latest'], 'download' => 1]) }}">Download<span class="sr-only"> {{ $row['kind']->title() }}</span></a>
                        @endif
                        @can('reservations.edit')
                            @if (App\Domain\Emails\EmailKind::forDocument($row['kind']))
                                <button type="button" class="{{ $link }}" wire:click="emailDocument('{{ $row['kind']->value }}')" wire:loading.attr="disabled">Email<span class="sr-only"> {{ $row['kind']->title() }} to the renter</span></button>
                            @endif
                            <button type="button" class="{{ $link }}" wire:click="issueDocument('{{ $row['kind']->value }}')" wire:loading.attr="disabled">{{ $row['latest'] ? 'Regenerate' : 'Create' }}<span class="sr-only"> {{ $row['kind']->title() }}</span></button>
                        @endcan
                    </li>
                @endforeach
                @break
            @case('emails')
                @forelse ($this->emailLogs() as $e)
                    <li class="{{ $item }}">
                        <span class="rounded-full bg-subtle px-2 py-0.5 text-label-s font-medium text-ink-secondary">{{ $e->kind->code() }}</span>
                        <span class="flex min-w-0 flex-1 flex-col">
                            <span class="text-admin-body font-medium text-ink">{{ $e->kind->label() }}</span>
                            <span class="truncate text-label-s text-ink-secondary">{{ $e->subject }} · to {{ $e->to }}{{ $e->attachments ? ' · '.count($e->attachments).' '.str('attachment')->plural(count($e->attachments)) : '' }}</span>
                        </span>
                        @if ($e->status === 'failed')<x-status-badge tone="error" label="Not sent" />@endif
                        <span class="text-label-s text-ink-secondary">{{ LocalTime::format($e->created_at, 'M j, g:i A') }}</span>
                        <a class="{{ $link }}" href="{{ route('admin.email', $e) }}" target="_blank" rel="noopener">Preview<span class="sr-only"> {{ $e->kind->label() }}</span></a>
                    </li>
                @empty
                    <li class="py-3 text-admin-body text-ink-secondary">No emails sent for this booking yet.</li>
                @endforelse
                @break
        @endswitch
    </ul>
</section>
