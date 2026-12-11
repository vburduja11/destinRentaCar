<?php

namespace App\Domain\Staff;

use App\Enums\StaffRole;
use App\Models\User;
use Filament\Auth\Notifications\ResetPassword;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Notion I4/I8 Staff: invite, change role, deactivate (never delete, so history keeps names), reset two-step login. Owner only. */
final class StaffAccounts
{
    /** A new staff member sets their own password from the emailed link. */
    public function invite(string $name, string $email, ?string $phone, StaffRole $role, User $by): User
    {
        $this->notAgency(null, $role);
        $user = User::create(['name' => $name, 'email' => mb_strtolower(trim($email)), 'phone' => $phone, 'password' => Str::password(40), 'is_active' => true]);
        $user->syncRoles([$role->value]);
        $this->sendPasswordLink($user);
        activity()->performedOn($user)->causedBy($by)->log('Staff invited as '.$role->value);

        return $user;
    }

    public function changeRole(User $user, StaffRole $role, User $by): void
    {
        $this->notAgency($user, $role);
        if ($user->hasRole(StaffRole::Owner->value) && $role !== StaffRole::Owner) {
            $this->keepAnOwner($user);
        }
        $user->syncRoles([$role->value]);
        activity()->performedOn($user)->causedBy($by)->log('Role changed to '.$role->value);
    }

    public function deactivate(User $user, User $by): void
    {
        if ($user->is($by)) {
            throw ValidationException::withMessages(['user' => 'You cannot deactivate your own account.']);
        }
        $this->notAgency($user);
        if ($user->hasRole(StaffRole::Owner->value)) {
            $this->keepAnOwner($user);
        }
        $user->forceFill(['is_active' => false, 'remember_token' => null])->save();
        DB::table('sessions')->where('user_id', $user->id)->delete();   // signed out everywhere
        activity()->performedOn($user)->causedBy($by)->log('Staff deactivated');
    }

    public function reactivate(User $user, User $by): void
    {
        $user->forceFill(['is_active' => true])->save();
        activity()->performedOn($user)->causedBy($by)->log('Staff reactivated');
    }

    /** Lost phone: clear the authenticator and recovery codes; they set it up again at next login (when required). */
    public function resetMfa(User $user, User $by): void
    {
        $user->forceFill(['app_authentication_secret' => null, 'app_authentication_recovery_codes' => null])->save();
        activity()->performedOn($user)->causedBy($by)->log('Two-step login reset');
    }

    public function sendPasswordLink(User $user): void
    {
        $token = Password::broker()->createToken($user);
        $notification = new ResetPassword($token);
        $notification->url = Filament::getPanel('admin')->getResetPasswordUrl($token, $user);
        $user->notify($notification);
    }

    private function keepAnOwner(User $leaving): void
    {
        $others = User::role(StaffRole::Owner->value)->where('is_active', true)->whereKeyNot($leaving->id)->count();
        if ($others === 0) {
            throw ValidationException::withMessages(['user' => 'Keep at least one active Owner.']);
        }
    }

    /** The Agency role is given only by `php artisan agency:grant`; agency accounts are not managed here. */
    private function notAgency(?User $user, ?StaffRole $role = null): void
    {
        if ($role === StaffRole::Agency || $user?->hasRole(StaffRole::Agency->value)) {
            throw ValidationException::withMessages(['user' => 'Agency accounts are managed by the agency.']);
        }
    }
}
