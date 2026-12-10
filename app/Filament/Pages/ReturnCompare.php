<?php

namespace App\Filament\Pages;

use App\Domain\Deposits\Deposits;
use App\Domain\Deposits\DepositStatus;
use App\Domain\Inspections\ChargeLine;
use App\Domain\Inspections\InspectionKind;
use App\Domain\Inspections\ReturnCharges;
use App\Domain\Inspections\ReturnCompare as Compare;
use App\Domain\Inspections\ReturnComparison;
use App\Livewire\Concerns\ShowsGatewayErrors;
use App\Models\Deposit;
use App\Models\Inspection;
use App\Models\User;
use App\Support\Money;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Locked;

/** Figma A07b "iPad · Inspection — return compare" (388:2937). */
class ReturnCompare extends Page
{
    use ShowsGatewayErrors;

    protected static ?string $slug = 'inspections/{inspection}/compare';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.inspections.compare';

    #[Locked]
    public int $inspectionId;

    /** @var list<string> */
    public array $selected = [];

    public static function canAccess(): bool
    {
        return Auth::user()?->can('inspections.view') ?? false;
    }

    public function mount(int|string $inspection): void
    {
        $model = Inspection::query()->findOrFail((int) $inspection);
        abort_unless($model->kind === InspectionKind::Return && $model->isDone(), 404);
        $this->inspectionId = $model->id;
        $this->selected = collect($this->comparison()->charges)->filter(fn (ChargeLine $l) => $l->priced())->pluck('key')->all();
    }

    public function comparison(): ReturnComparison
    {
        return app(Compare::class)->for(Inspection::query()->with(['reservation.customer', 'reservation.vehicleClass', 'vehicle', 'damages'])->findOrFail($this->inspectionId));
    }

    public function getTitle(): string
    {
        return 'Return compare · '.($this->comparison()->return->vehicle->unit_number ?? 'car');
    }

    public function getSubheading(): HtmlString
    {
        $r = $this->comparison()->return->reservation;

        return new HtmlString(collect(['<a href="'.e(ReservationWorkspace::getUrl(['number' => $r->number])).'" class="font-medium text-ink underline decoration-border-strong underline-offset-4 hover:decoration-ink">#'.e($r->number).'</a>', e((string) $r->customer?->name), e((string) $r->vehicleClass?->displayName()), 'pickup vs return'])->filter()->implode(' · '));
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function added(): bool
    {
        return app(ReturnCharges::class)->alreadyAdded($this->comparison()->return);
    }

    public function addCharges(ReturnCharges $charges): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->can('inspections.view'), 403);
        if ($this->added()) {
            return;
        }
        $count = $charges->add($this->comparison()->return, $this->selected, $user);

        Notification::make()->success()->title($count === 0 ? 'No charges added' : $count.' '.str('charge')->plural($count).' added to #'.$this->comparison()->return->reservation->number)
            ->body($count === 0 ? 'Nothing was ticked.' : 'They are settled from the deposit with the return.')->send();
    }

    /** The deposit on this booking: held, settled, or none. */
    public function deposit(): ?Deposit
    {
        return app(Deposits::class)->current($this->comparison()->return->reservation);
    }

    /** Settle now instead of waiting for rule 7: keep what is owed, release the rest. */
    public function settleDeposit(Deposits $deposits): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->can('deposits.settle'), 403);
        $deposit = $this->deposit();
        if ($deposit === null || $deposit->status !== DepositStatus::Held) {
            return;
        }

        $deposit = $deposits->settle($deposit, $user);
        Notification::make()->success()->title('Deposit settled')
            ->body('Kept '.Money::format($deposit->kept_cents).', released '.Money::format($deposit->amount_cents - $deposit->kept_cents).'.')->send();
    }
}
