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
                    <span class="flex-1 text-admin-body text-ink">{{ $r->vehicleClass->displayName() }}{{ $r->vehicle ? ' · '.$r->vehicle->unit_number : ' · no car assigned yet (assigned at pickup)' }}</span>
                    @if ($r->vehicle)<a class="{{ $link }}" href="{{ route('filament.admin.resources.vehicles.view', $r->vehicle_id) }}">Open car</a>@endif
                </li>
                @break
            @case('drivers')
                @forelse ($r->drivers()->get() as $d)
                    <li class="{{ $item }}">
                        <span class="flex-1 text-admin-body text-ink">{{ $d->name }} · {{ $d->pivot->role === 'main' ? 'Main driver' : 'Additional driver' }}</span>
                        <x-status-badge :tone="$d->status->value === 'approved' ? 'success' : 'warning'" :label="$d->status->label()" />
                        @if (in_array($d->status->value, ['pending', 'needs_photo'], true))<a class="{{ $link }}" href="{{ DriverApproval::getUrl(['driver' => $d->id]) }}">Review</a>@endif
                    </li>
                @empty
                    <li class="py-3 text-admin-body text-ink-secondary">No driver details sent yet.</li>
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
                        @if ($e->status === 'failed')<x-status-badge tone="danger" label="Not sent" />@endif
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
