<?php

namespace App\Domain\Drivers;

use App\Domain\Emails\BookingNotifier;
use App\Domain\Settings\Policy;
use App\Models\Driver;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Staff check each license by hand (rule 22). Only the roles the owner picked may decide, and approving needs every
 * check the owner put on the list. Asking for a new photo or rejecting always needs a reason.
 */
class DriverReview
{
    /** Labels as in Figma A10; the owner picks which ones are required (drivers.license_checklist). */
    public const CHECKS = [
        'photo_clear' => 'Photo is clear and readable',
        'name_matches' => 'Name matches the booking',
        'not_expired' => 'License is not expired',
        'age_ok' => 'Age meets the minimum',
        'address_matches' => 'Address matches the license',
        'insurance_valid' => 'Insurance card is valid for the trip dates',
    ];

    public function __construct(private readonly Policy $policy) {}

    /**
     * Drivers waiting for a check, soonest pickup first.
     *
     * @return Builder<Driver>
     */
    public function queue(): Builder
    {
        return Driver::query()
            ->where('status', DriverStatus::Pending)
            ->withMin('reservations as next_pickup_at', 'pickup_at')
            ->orderByRaw('next_pickup_at is null, next_pickup_at')
            ->orderBy('submitted_at');
    }

    /** Rule 23: what renters are told while their license waits. */
    public function waitingMessage(): string
    {
        $hours = $this->targetHours();

        return $hours === null ? 'Usually within a few hours.' : 'Usually within '.$hours.' '.str('hour')->plural($hours).'.';
    }

    /** Rule 23 "We aim to check within", in hours; null while not set. */
    public function targetHours(): ?int
    {
        $hours = $this->policy->get('drivers.approval_target_hours');

        return is_int($hours) && $hours > 0 ? $hours : null;
    }

    /** @return array<string, string> key => label, in Figma order */
    public function checklist(): array
    {
        $chosen = $this->policy->get('drivers.license_checklist');
        $chosen = is_array($chosen) && $chosen !== [] ? $chosen : array_keys(self::CHECKS);

        return array_filter(self::CHECKS, fn (string $key) => in_array($key, $chosen, true), ARRAY_FILTER_USE_KEY);
    }

    /** @return list<string> */
    public function approverRoles(): array
    {
        $roles = $this->policy->get('drivers.license_approver_roles');

        return is_array($roles) && $roles !== [] ? array_values($roles) : ['Owner', 'Manager', 'Counter staff'];
    }

    public function canDecide(User $user): bool
    {
        return $user->hasAnyRole($this->approverRoles());
    }

    /** @param list<string> $ticked */
    public function approve(Driver $driver, User $by, array $ticked): void
    {
        $this->authorise($by);
        $missing = array_diff(array_keys($this->checklist()), $ticked);
        if ($missing !== []) {
            throw ValidationException::withMessages(['checks' => 'Tick every check before approving: '.implode(', ', array_map(fn ($k) => strtolower(self::CHECKS[$k]), $missing)).'.']);
        }
        // fix/input-validation: never approve a document that has run out or ends before the trip.
        $problems = app(DocumentValidity::class)->approvalProblems($driver);
        if ($problems !== []) {
            throw ValidationException::withMessages(['checks' => implode(' ', $problems)]);
        }
        $this->decide($driver, $by, DriverStatus::Approved, null, array_values(array_intersect(array_keys($this->checklist()), $ticked)), 'Driver approved');
    }

    public function askForNewPhoto(Driver $driver, User $by, string $reason): void
    {
        $this->authorise($by);
        $this->decide($driver, $by, DriverStatus::NeedsPhoto, $this->reason($reason), null, 'New license photo requested');
    }

    public function reject(Driver $driver, User $by, string $reason): void
    {
        $this->authorise($by);
        $this->decide($driver, $by, DriverStatus::Rejected, $this->reason($reason), null, 'Driver not approved');
    }

    /** @param list<string>|null $checklist */
    private function decide(Driver $driver, User $by, DriverStatus $status, ?string $reason, ?array $checklist, string $log): void
    {
        $driver->update([
            'status' => $status,
            'review_reason' => $reason,
            'checklist' => $checklist,
            'reviewed_by' => $by->id,
            'reviewed_at' => now(),
        ]);
        // Never personal data in the log: who decided, and the reason staff typed.
        activity()->performedOn($driver)->causedBy($by)->withProperties(array_filter(['reason' => $reason]))->log($log);
        app(BookingNotifier::class)->driverDecided($driver, $by);
    }

    private function reason(string $reason): string
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Write a short reason so the renter knows what to do.']);
        }

        return mb_substr($reason, 0, 500);
    }

    private function authorise(User $user): void
    {
        if (! $this->canDecide($user)) {
            throw new AuthorizationException('Only '.implode(' and ', $this->approverRoles()).' can approve drivers.');
        }
    }
}
