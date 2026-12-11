<?php

namespace App\Filament\Clusters\Agency\Pages;

use App\Domain\Agency\Actions\SaveSeoOverride;
use App\Domain\Agency\PageOverrides;
use App\Domain\Site\Seo\DirectAnswers;
use App\Domain\Site\Seo\PublicPages;
use App\Domain\Site\Seo\SeoPage;
use App\Filament\Clusters\Agency\AgencyPage;
use App\Models\SeoOverride;
use App\Models\User;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;

/**
 * Agency › Page SEO: per-page title, meta description, share image, canonical, noindex, H1 and intro. Each empty
 * field falls back to the generated default, shown as the placeholder; a live Google snippet preview with
 * character counters sits beside the form.
 */
class PageSeo extends AgencyPage
{
    protected string $view = 'filament.agency.page-seo';

    protected static ?string $title = 'Page SEO';

    protected static ?string $slug = 'page-seo';

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentMagnifyingGlass;

    #[Url(as: 'page')]
    public string $pageKey = 'home';

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(): void
    {
        $this->load();
    }

    public function updatedPageKey(): void
    {
        $this->load();
    }

    /** @return list<SeoPage> */
    public function pages(): array
    {
        return app(PublicPages::class)->builtIn();
    }

    public function current(): ?SeoPage
    {
        return collect($this->pages())->firstWhere('key', $this->pageKey);
    }

    public function defaultIntro(): ?string
    {
        return app(DirectAnswers::class)->generated($this->pageKey);
    }

    /** @return array<string, bool> keys with an override */
    public function overridden(): array
    {
        return SeoOverride::query()->pluck('page_key')->flip()->map(fn () => true)->all();
    }

    public function save(): void
    {
        $page = $this->current();
        abort_if($page === null, 404);
        $this->resetValidation();
        try {
            /** @var User $user */
            $user = auth()->user();
            app(SaveSeoOverride::class)->handle($user, $page->key, $this->form, $page->address());
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $k) => ["form.{$k}" => $m])->all());
        }
        app(PageOverrides::class)->flush();
        Notification::make()->success()->title('Saved')->body('Empty fields use the generated text.')->send();
    }

    public function resetPage(): void
    {
        $this->form = array_fill_keys(SaveSeoOverride::FIELDS, null);
        $this->form['noindex'] = false;
        $this->save();
    }

    private function load(): void
    {
        $o = SeoOverride::query()->where('page_key', $this->pageKey)->first();
        $this->form = collect(SaveSeoOverride::FIELDS)->mapWithKeys(fn ($f) => [$f => $o?->{$f}])->all();
        $this->form['noindex'] = (bool) $o?->noindex;
        $this->resetValidation();
    }
}
