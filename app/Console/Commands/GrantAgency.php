<?php

namespace App\Console\Commands;

use App\Enums\StaffRole;
use App\Models\User;
use Illuminate\Console\Command;
use Spatie\Permission\Models\Role;

/** SEO phase 2: the only way to give the Agency role (never from the owner's Staff screen). */
class GrantAgency extends Command
{
    protected $signature = 'agency:grant {email : An existing staff login} {--revoke : Take the Agency role away (the account becomes a Manager)}';

    protected $description = 'Give (or take away) the Agency role: SEO, marketing and technical, above the owner';

    public function handle(): int
    {
        $user = User::query()->where('email', (string) $this->argument('email'))->first();
        if ($user === null) {
            $this->error('No staff login with that email. Create the login first (Settings › Staff), then run this again.');

            return self::FAILURE;
        }

        Role::findOrCreate(StaffRole::Agency->value, 'web');
        if ($this->option('revoke')) {
            $user->syncRoles([StaffRole::Manager->value]);
            activity()->performedOn($user)->log('Agency role removed (command line)');
            $this->info('Agency role removed. The account is now a Manager.');

            return self::SUCCESS;
        }

        $user->syncRoles([StaffRole::Agency->value]);
        $user->forceFill(['is_active' => true])->save();
        activity()->performedOn($user)->log('Agency role given (command line)');
        $this->info('Agency role given. The account sees the Agency area at next page load.');

        return self::SUCCESS;
    }
}
