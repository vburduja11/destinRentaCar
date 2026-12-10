<?php

namespace App\Domain\Documents;

use App\Domain\Deposits\RefundStatus;
use App\Domain\Inspections\InspectionStatus;
use App\Domain\Settings\BusinessIdentity;
use App\Models\Agreement;
use App\Models\Deposit;
use App\Models\Document;
use App\Models\Inspection;
use App\Models\Refund;
use App\Models\Reservation;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Issues the PDFs (spec §6): rendered from Blade with dompdf on US Letter, stored on the private
 * "documents" disk, every version kept with its SHA-256. The numbers follow Figma: RA-10458,
 * INV-10458-1 (booking), INV-10458-2… (additional charges), RF-10458-1 (refunds).
 */
final class Documents
{
    public const DISK = 'documents';

    public function __construct(private readonly BusinessIdentity $business) {}

    public function issue(DocumentKind $kind, Reservation $reservation, ?Model $source = null, ?User $by = null): Document
    {
        return DB::transaction(function () use ($kind, $reservation, $source, $by) {
            Reservation::query()->whereKey($reservation->id)->lockForUpdate()->firstOrFail();
            $number = $this->number($kind, $reservation, $source);
            $version = (int) Document::query()->where('kind', $kind)->where('number', $number)->max('version') + 1;
            $bytes = $this->pdf($kind, $reservation, $source, ['number' => $number, 'version' => $version]);
            $path = $reservation->number.'/'.$kind->slug().'-'.$number.'-v'.$version.'-'.bin2hex(random_bytes(4)).'.pdf';
            Storage::disk(self::DISK)->put($path, $bytes);

            return Document::create([
                'reservation_id' => $reservation->id,
                'kind' => $kind,
                'number' => $number,
                'version' => $version,
                'source_type' => $source?->getMorphClass(),
                'source_id' => $source?->getKey(),
                'path' => $path,
                'size' => strlen($bytes),
                'sha256' => hash('sha256', $bytes),
                'created_by' => $by?->id,
            ]);
        });
    }

    /** The newest version, issuing the first one if there is none yet. */
    public function latestOrIssue(DocumentKind $kind, Reservation $reservation, ?Model $source = null, ?User $by = null): Document
    {
        return $this->latest($reservation, $kind, $source) ?? $this->issue($kind, $reservation, $source, $by);
    }

    public function latest(Reservation $reservation, DocumentKind $kind, ?Model $source = null): ?Document
    {
        return Document::query()->where('reservation_id', $reservation->id)->where('kind', $kind)
            ->when($source !== null, fn ($q) => $q->where('source_type', $source->getMorphClass())->where('source_id', $source->getKey()))
            ->orderByDesc('version')->orderByDesc('id')->first();
    }

    /**
     * What a renter can download from Manage My Booking right now, and what each copy is about.
     *
     * @return array<string, ?Model> kind value => source (null = about the booking)
     */
    public function forRenter(Reservation $reservation): array
    {
        $out = ['confirmation' => null, 'invoice' => null];
        $agreement = (new DocumentFacts($reservation))->agreement();
        if ($agreement !== null && $agreement->isSigned()) {
            $out['agreement'] = $agreement;
        }
        if ($reservation->inspections()->where('status', InspectionStatus::Completed)->exists()) {
            $out['inspection'] = null;
        }
        $deposit = $reservation->deposits()->whereNotNull('placed_at')->latest('attempt')->first();
        if ($deposit !== null) {
            $out['deposit_hold'] = $deposit;
            if ($deposit->settled_at !== null) {
                $out['deposit_release'] = $deposit;
            }
        }
        if ($reservation->lines()->where('stage', 'return')->exists()) {
            $out['additional_charges'] = null;
        }
        $refund = $reservation->refunds()->where('status', RefundStatus::Succeeded)->latest('id')->first();
        if ($refund !== null) {
            $out['refund'] = $refund;
        }

        return $out;
    }

    public function contents(Document $document): string
    {
        return (string) Storage::disk(self::DISK)->get($document->path);
    }

    /** @param array{number?: string, version?: int} $meta */
    public function pdf(DocumentKind $kind, Reservation $reservation, ?Model $source = null, array $meta = []): string
    {
        $pdf = Pdf::loadHTML($this->html($kind, $reservation, $source, $meta))
            ->setPaper('letter')
            ->setOption([
                'fontDir' => storage_path('fonts'),
                'fontCache' => storage_path('fonts'),
                'chroot' => [resource_path('fonts'), public_path('images')],
                'isRemoteEnabled' => false,
                'isPhpEnabled' => false,
                'defaultFont' => 'Geist',
                'dpi' => 72,
            ]);
        $dompdf = $pdf->getDomPDF();
        $dompdf->render();
        // "Page x of y" bottom right, in the footer band (CSS counter(pages) is not reliable in dompdf).
        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('Geist', 'normal');
        $canvas->page_text($canvas->get_width() - 36 - 44, $canvas->get_height() - 36 + 5, 'Page {PAGE_NUM} of {PAGE_COUNT}', $font, 6.5, [0.059, 0.102, 0.11]);

        return (string) $dompdf->output();
    }

    /** @param array{number?: string, version?: int} $meta */
    public function html(DocumentKind $kind, Reservation $reservation, ?Model $source = null, array $meta = []): string
    {
        $reservation->loadMissing(['customer', 'vehicleClass', 'vehicle', 'pickupLocation', 'returnLocation']);

        return view('pdf.'.$kind->value, [
            'kind' => $kind,
            'r' => $reservation,
            'source' => $source,
            'f' => new DocumentFacts($reservation),
            'business' => $this->business,
            'number' => $meta['number'] ?? $this->number($kind, $reservation, $source),
            'version' => $meta['version'] ?? 1,
            'issuedAt' => now(),
        ])->render();
    }

    public function number(DocumentKind $kind, Reservation $reservation, ?Model $source = null): string
    {
        $digits = preg_replace('/^DRC-/', '', (string) $reservation->number);

        return match ($kind) {
            DocumentKind::Agreement => $source instanceof Agreement ? $source->number : 'RA-'.$digits,
            DocumentKind::Inspection => 'IR-'.$digits.($source instanceof Inspection ? '-'.$source->kind->value : ''),
            DocumentKind::Invoice => 'INV-'.$digits.'-1',
            DocumentKind::AdditionalCharges => 'INV-'.$digits.'-2',
            DocumentKind::Refund => 'RF-'.$digits.'-'.($source instanceof Refund
                ? Refund::query()->where('reservation_id', $reservation->id)->where('id', '<=', $source->id)->count() : 1),
            DocumentKind::DepositHold, DocumentKind::DepositRelease => ($source instanceof Deposit ? 'DEP-'.$digits.'-'.$source->attempt : 'DEP-'.$digits),
            DocumentKind::Confirmation => (string) $reservation->number,
        };
    }
}
