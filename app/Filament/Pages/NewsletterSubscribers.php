<?php

namespace App\Filament\Pages;

use App\Models\NewsletterSubscriber;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;

/** Fleet & customers › Newsletter: footer signups (double opt-in). Owner and Manager; CSV of confirmed addresses. */
class NewsletterSubscribers extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'drc-customers';

    protected static string|\UnitEnum|null $navigationGroup = 'Fleet & customers';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Newsletter';

    protected static ?string $title = 'Newsletter';

    protected static ?string $slug = 'newsletter';

    protected string $view = 'filament.customers.newsletter';

    public static function canAccess(): bool
    {
        return Auth::user()?->can('reports.view') ?? false;
    }

    public function getSubheading(): string
    {
        $active = NewsletterSubscriber::whereNotNull('confirmed_at')->whereNull('unsubscribed_at')->count();

        return "{$active} confirmed ".str('subscriber')->plural($active).'. People sign up in the website footer and confirm by email; only confirmed addresses are in the CSV.';
    }

    /** @return list<Action> */
    protected function getHeaderActions(): array
    {
        return [Action::make('csv')->label('Download CSV')->url(route('admin.newsletter.csv'))];
    }

    /** @return Collection<int, NewsletterSubscriber> */
    public function rows(): Collection
    {
        return NewsletterSubscriber::latest()->limit(500)->get();
    }
}
