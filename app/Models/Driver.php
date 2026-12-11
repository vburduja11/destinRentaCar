<?php

namespace App\Models;

use App\Domain\Drivers\DriverStatus;
use App\Domain\Drivers\MainDriverIntake;
use App\Models\Concerns\StoresPhoneE164;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A person who drives: the renter or an additional driver. Personal data is encrypted and shown masked to the last 4
 * (CLAUDE.md). The license number also has an HMAC so staff can look it up without decrypting every row.
 *
 * @property int $id
 * @property string $public_id
 * @property int|null $customer_id
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property string $dob
 * @property string|null $address
 * @property string $license_number
 * @property string $license_state
 * @property CarbonImmutable|null $license_issued
 * @property CarbonImmutable $license_expires
 * @property string|null $insurer
 * @property string|null $policy_number
 * @property CarbonImmutable|null $insurance_expires
 * @property DriverStatus $status
 * @property list<string>|null $checklist
 * @property string|null $license_name
 * @property string|null $insured_name
 * @property list<string>|null $review_flags
 * @property int|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 * @property string|null $review_reason
 * @property CarbonImmutable|null $submitted_at
 * @property CarbonImmutable $created_at
 */
class Driver extends Model
{
    use HasUlids, SoftDeletes;
    use StoresPhoneE164;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'dob' => 'encrypted',
            'address' => 'encrypted',
            'address_city' => 'encrypted',
            'address_zip' => 'encrypted',
            'license_number' => 'encrypted',
            'policy_number' => 'encrypted',
            'license_issued' => 'immutable_date',
            'license_expires' => 'immutable_date',
            'insurance_expires' => 'immutable_date',
            'status' => DriverStatus::class,
            'checklist' => 'array',
            'review_flags' => 'array',
            'reviewed_at' => 'immutable_datetime',
            'submitted_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    protected static function booted(): void
    {
        static::saving(function (Driver $driver) {
            if ($driver->isDirty('license_number')) {
                $driver->license_hash = self::licenseHash($driver->license_number);
            }
        });
    }

    public static function licenseHash(string $number): string
    {
        $key = (string) config('app.key');

        return hash_hmac('sha256', strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $number)), $key);
    }

    /** @param Builder<Driver> $query */
    public function scopeWhereLicense(Builder $query, string $number): void
    {
        $query->where('license_hash', self::licenseHash($number));
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** @return HasMany<LicenseImage, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(LicenseImage::class);
    }

    /** @return BelongsToMany<Reservation, $this> */
    public function reservations(): BelongsToMany
    {
        return $this->belongsToMany(Reservation::class, 'reservation_drivers')->withPivot('role')->withTimestamps();
    }

    public function image(string $kind): ?LicenseImage
    {
        return $this->images->firstWhere('kind', $kind);
    }

    public function age(?\DateTimeInterface $on = null): int
    {
        return (int) CarbonImmutable::parse($this->dob)->diffInYears($on ?? now(), true);
    }

    public function maskedLicense(): string
    {
        return self::mask($this->license_number);
    }

    /** "100 Example St, Springfield, IL 62701": street, city, state and ZIP as one line (older records: street only). */
    public function homeAddress(): ?string
    {
        $state = $this->address_state;
        if ($state !== null && str_ends_with($state, ', USA')) {
            $state = MainDriverIntake::stateCode($state);
        }
        $line = collect([$this->address, $this->address_city, trim(($state ?? '').' '.($this->address_zip ?? ''))])
            ->map(fn ($p) => trim((string) $p))->filter()->join(', ');

        return $line === '' ? null : $line;
    }

    public function maskedPolicy(): ?string
    {
        return $this->policy_number === null || $this->policy_number === '' ? null : self::mask($this->policy_number);
    }

    public function maskedDob(): string
    {
        return '•••• · age '.$this->age();
    }

    public static function mask(string $value): string
    {
        $clean = (string) preg_replace('/[^A-Za-z0-9]/', '', $value);

        return '•••• '.substr($clean, -4);
    }
}
