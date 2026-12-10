<?php

namespace App\Filament\Pages;

use App\Models\Customer;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;

/** Fleet & customers › Customers: everyone who has booked, one row each, opening the profile (Figma A10b). */
class Customers extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'drc-customers';

    protected static string|\UnitEnum|null $navigationGroup = 'Fleet & customers';

    protected static ?int $navigationSort = 3;

    protected static ?string $title = 'Customers';

    protected static ?string $slug = 'customers';

    protected string $view = 'filament.customers.index';

    #[Url(as: 'q')]
    public string $search = '';

    public static function canAccess(): bool
    {
        return Auth::user()?->can('reservations.view') ?? false;
    }

    public function getSubheading(): string
    {
        return 'Everyone who has booked. Open a customer to see their trips and ID details (masked).';
    }

    /** @return Collection<int, Customer> */
    public function rows(): Collection
    {
        $term = trim($this->search);

        return Customer::query()
            ->withCount('reservations')
            ->withMax('reservations', 'pickup_at')
            ->when($term !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%")->orWhere('phone', 'like', "%{$term}%")))
            ->orderBy('name')->limit(200)->get();
    }
}
