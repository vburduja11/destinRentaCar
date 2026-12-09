<?php

namespace App\Models;

use App\Domain\Agreements\AgreementStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A rental agreement (RA-…) for one booking. Read-only once signed: a change voids it and
 * issues the next version with the same number.
 *
 * @property int $id
 * @property string $number
 * @property int $version
 * @property int $reservation_id
 * @property int $agreement_template_id
 * @property AgreementStatus $status
 * @property string $terms_html
 * @property array<string, string>|null $initials
 * @property list<list<array{0: float|int, 1: float|int}>>|null $renter_signature
 * @property Carbon|null $renter_signed_at
 * @property Carbon|null $esign_consent_at
 * @property int|null $clerk_id
 * @property list<list<array{0: float|int, 1: float|int}>>|null $clerk_signature
 * @property Carbon|null $clerk_signed_at
 * @property string|null $signed_via
 * @property string|null $signer_ip
 * @property string|null $signer_agent
 * @property string|null $content_hash
 * @property int|null $voided_by
 * @property Carbon|null $voided_at
 * @property string|null $void_reason
 * @property Carbon $created_at
 */
class Agreement extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => AgreementStatus::class,
            'version' => 'integer',
            'initials' => 'array',
            'renter_signature' => 'array',
            'clerk_signature' => 'array',
            'renter_signed_at' => 'datetime',
            'esign_consent_at' => 'datetime',
            'clerk_signed_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Reservation, $this> */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /** @return BelongsTo<AgreementTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(AgreementTemplate::class, 'agreement_template_id');
    }

    /** @return BelongsTo<User, $this> */
    public function clerk(): BelongsTo
    {
        return $this->belongsTo(User::class, 'clerk_id');
    }

    /** @return BelongsTo<User, $this> */
    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function label(): string
    {
        return $this->number.' · v'.$this->version;
    }

    public function isSigned(): bool
    {
        return $this->status === AgreementStatus::Signed;
    }

    /** The drawn signature as an SVG path ("M10 40 L30 10 …"), or null. */
    public function signaturePath(string $who): ?string
    {
        $strokes = $who === 'clerk' ? $this->clerk_signature : $this->renter_signature;
        if (! is_array($strokes) || $strokes === []) {
            return null;
        }

        return collect($strokes)
            ->map(fn (array $stroke) => collect($stroke)
                ->map(fn (array $p, int $i) => ($i === 0 ? 'M' : 'L').round((float) $p[0], 1).' '.round((float) $p[1], 1))
                ->implode(' '))
            ->implode(' ');
    }
}
