<?php

namespace App\Policies;

use App\Models\User;

/** Notion I4: fleet, extras and zones → Owner and Manager change them, counter staff view only. */
abstract class FleetRecordPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('fleet.view');
    }

    public function view(User $user, mixed $record): bool
    {
        return $user->can('fleet.view');
    }

    public function create(User $user): bool
    {
        return $user->can('fleet.manage');
    }

    public function update(User $user, mixed $record): bool
    {
        return $user->can('fleet.manage');
    }

    public function delete(User $user, mixed $record): bool
    {
        return $user->can('fleet.manage');
    }

    public function deleteAny(User $user): bool
    {
        return $user->can('fleet.manage');
    }
}
