<?php

namespace App\Filament\Clusters\Agency\Pages;

use App\Domain\Settings\Actions\SaveSettings;
use App\Domain\Settings\BusinessIdentity;
use App\Domain\Settings\Policy;
use App\Domain\Settings\PolicyCatalog;
use App\Domain\Site\Faq;
use App\Domain\Site\FaqCatalog;
use App\Domain\Site\Seo\LandingPages;
use App\Domain\Site\Seo\SiteFacts;
use App\Filament\Clusters\Agency\AgencyPage;
use App\Models\User;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * Agency › Google Business Profile: a checklist (categories, services, photos, posts, Q&A, reviews) with the
 * exact text to copy from the website's own settings, so the profile and the site always say the same thing.
 */
class GoogleBusinessProfile extends AgencyPage
{
    protected string $view = 'filament.agency.gbp';

    protected static ?string $title = 'Google Business Profile';

    protected static ?string $slug = 'google-business-profile';

    protected static ?int $navigationSort = 8;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    /** @var list<string> */
    public array $done = [];

    public function mount(): void
    {
        $this->done = array_values((array) (app(Policy::class)->get('seo.gbp_checklist') ?? []));
    }

    /** @return array<string, string> */
    public function items(): array
    {
        return PolicyCatalog::GBP_CHECKLIST;
    }

    /** @return array<string, mixed> What to copy into the profile, from the site's own settings. */
    public function copy(): array
    {
        $business = app(BusinessIdentity::class);
        $facts = app(SiteFacts::class);
        $landing = app(LandingPages::class);

        return [
            'name' => $business->name(),
            'address' => $business->addressOneLine(),
            'phone' => $business->phone(),
            'website' => url('/'),
            'booking' => route('book'),
            'hours' => $facts->hoursTable(),
            'services' => array_map(fn (string $s) => LandingPages::CARS[$s]['label'], $landing->carSlugs()),
            'airports' => $facts->airports()->map(fn ($l) => $l->siteSubtitle().' ('.strtoupper((string) $l->code).')')->all(),
            'questions' => collect(app(FaqCatalog::class)->grouped())->flatten(1)->reject(fn (Faq $f) => $f->pending)->unique('question')->take(10)->values()->all(),
            'review' => $facts->text('business.google_review_url'),
        ];
    }

    public function save(): void
    {
        /** @var User $user */
        $user = auth()->user();
        $done = array_values(array_intersect(array_keys(PolicyCatalog::GBP_CHECKLIST), $this->done));
        app(SaveSettings::class)->handle($user, ['seo.gbp_checklist' => $done ?: null], [PolicyCatalog::field('seo.gbp_checklist')], 'agency.manage');
        Notification::make()->success()->title('Checklist saved')->send();
    }
}
