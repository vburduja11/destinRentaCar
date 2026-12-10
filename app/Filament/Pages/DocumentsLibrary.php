<?php

namespace App\Filament\Pages;

use App\Domain\Documents\DocumentKind;
use App\Models\Document;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;

/** Operations › Documents (Figma A15 397:4994): the newest version of every PDF; older versions stay on the booking. */
class DocumentsLibrary extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'drc-documents';

    protected static string|\UnitEnum|null $navigationGroup = 'Operations';

    protected static ?int $navigationSort = 7;

    protected static ?string $navigationLabel = 'Documents';

    protected static ?string $title = 'Documents';

    protected static ?string $slug = 'documents';

    protected string $view = 'filament.documents.index';

    /** Figma filter chips → document kinds. */
    public const TYPES = [
        'all' => ['All types', []],
        'agreements' => ['Agreements', [DocumentKind::Agreement]],
        'receipts' => ['Receipts', [DocumentKind::Invoice, DocumentKind::DepositHold, DocumentKind::AdditionalCharges, DocumentKind::DepositRelease]],
        'confirmation' => ['Confirmations', [DocumentKind::Confirmation]],
        'inspections' => ['Inspection reports', [DocumentKind::Inspection]],
        'refunds' => ['Refund notes', [DocumentKind::Refund]],
    ];

    #[Url]
    public string $type = 'all';

    #[Url(as: 'q')]
    public string $search = '';

    public static function canAccess(): bool
    {
        return Auth::user()?->can('reservations.view') ?? false;
    }

    public function getSubheading(): string
    {
        return 'Latest version of every PDF. Older versions stay on the booking.';
    }

    /** @return Collection<int, Document> */
    public function rows(): Collection
    {
        $kinds = self::TYPES[$this->type][1] ?? [];
        $term = trim(ltrim($this->search, '#'));

        return Document::query()
            ->with(['reservation.customer'])
            ->whereIn('id', Document::query()->selectRaw('MAX(id)')->groupBy('reservation_id', 'kind', 'number'))
            ->when($kinds !== [], fn (Builder $q) => $q->whereIn('kind', $kinds))
            ->when($term !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('number', 'like', "%{$term}%")
                ->orWhereHas('reservation', fn (Builder $r) => $r->where('number', 'like', "%{$term}%")
                    ->orWhereHas('customer', fn (Builder $c) => $c->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%")))))
            ->latest('id')->limit(200)->get();
    }
}
