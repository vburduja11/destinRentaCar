<?php

namespace App\Filament\Pages;

use App\Domain\Documents\DocumentKind;
use App\Domain\Emails\EmailKind;
use App\Domain\Emails\Emails;
use App\Models\Deposit;
use App\Models\Document;
use App\Models\Refund;
use Filament\Notifications\Notification;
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

    /** "Email": send the renter the email that carries this document. */
    public function emailDocument(int $id, Emails $emails): void
    {
        abort_unless(Auth::user()?->can('reservations.edit'), 403);
        $doc = Document::query()->with('reservation', 'source')->findOrFail($id);
        $kind = EmailKind::forDocument($doc->kind);
        abort_if($kind === null, 404);
        $source = $doc->source;
        $ctx = array_filter(['deposit' => $source instanceof Deposit ? $source : null, 'refund' => $source instanceof Refund ? $source : null]);
        $logs = $emails->send($kind, $doc->reservation, $ctx, Auth::user());
        $ok = $logs !== [] && $logs[0]->status === 'sent';
        Notification::make()->{$ok ? 'success' : 'danger'}()->title($ok ? $doc->kind->title().' emailed to '.$logs[0]->to : 'The email could not be sent')->send();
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
