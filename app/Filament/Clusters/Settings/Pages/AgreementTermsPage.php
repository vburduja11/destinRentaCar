<?php

namespace App\Filament\Clusters\Settings\Pages;

use App\Domain\Agreements\AgreementTerms;
use App\Filament\Clusters\Settings\SettingsCluster;
use App\Models\AgreementTemplate;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Settings › Rental terms. Each save is a new version (signed agreements keep the version they were signed
 * on). Managers write, the owner approves (I4: manager edits, does not approve).
 */
class AgreementTermsPage extends Page
{
    protected string $view = 'filament.clusters.settings.pages.agreement-terms';

    protected static ?string $cluster = SettingsCluster::class;

    protected static ?string $title = 'Rental terms';

    protected static ?string $slug = 'rental-terms';

    protected static ?int $navigationSort = 3;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    public string $body = '';

    public static function canAccess(): bool
    {
        return Auth::user()?->can('settings.view') ?? false;
    }

    public function getSubheading(): string
    {
        return 'Each save becomes a new version. Signed agreements keep the version they were signed on.';
    }

    public function mount(): void
    {
        $this->body = AgreementTemplate::latestVersion()->body ?? '';
    }

    /** @return Collection<int, AgreementTemplate> */
    public function versions(): Collection
    {
        return AgreementTemplate::query()->with(['author', 'approver'])->orderByDesc('version')->get();
    }

    public function preview(): string
    {
        return app(AgreementTerms::class)->html(new AgreementTemplate(['body' => $this->body]));
    }

    public function canEdit(): bool
    {
        return Auth::user()?->can('settings.edit') ?? false;
    }

    public function canApprove(): bool
    {
        return Auth::user()?->can('settings.approve') ?? false;
    }

    public function saveVersion(): void
    {
        abort_unless($this->canEdit(), 403);
        $this->validate(['body' => ['required', 'string', 'max:100000', function (string $attribute, mixed $value, \Closure $fail) {
            if (! AgreementTerms::hasFloridaNotice((string) $value)) {
                $fail('Keep the Florida insurance notice word for word (§ 627.7263). It must be on every agreement.');
            }
        }]]);

        $latest = AgreementTemplate::latestVersion();
        if ($latest !== null && trim($latest->body) === trim($this->body)) {
            Notification::make()->info()->title('No changes to save')->send();

            return;
        }

        $version = AgreementTemplate::create([
            'version' => ($latest->version ?? 0) + 1,
            'body' => $this->body,
            'created_by' => Auth::id(),
        ]);
        activity()->performedOn($version)->causedBy(Auth::user())->log('Rental terms version '.$version->version.' saved');
        Notification::make()->success()->title('Version '.$version->version.' saved')->body('New agreements use it. The owner approves it.')->send();
    }

    public function approve(int $id): void
    {
        abort_unless($this->canApprove(), 403);
        $version = AgreementTemplate::query()->findOrFail($id);
        $version->update(['approved_by' => Auth::id(), 'approved_at' => now()]);
        activity()->performedOn($version)->causedBy(Auth::user())->log('Rental terms version '.$version->version.' approved');
        Notification::make()->success()->title('Version '.$version->version.' approved')->send();
    }
}
