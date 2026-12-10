<?php

namespace App\Filament\Clusters\Settings\Resources\Staff\Pages;

use App\Domain\Staff\StaffAccounts;
use App\Enums\StaffRole;
use App\Filament\Clusters\Settings\Resources\Staff\StaffResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Auth;

class ListStaff extends ListRecords
{
    protected static string $resource = StaffResource::class;

    public function getSubheading(): string
    {
        return 'Owner only. Staff are deactivated, never deleted, so bookings keep their names.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('invite')->label('Invite staff')->schema(StaffResource::inviteForm())
                ->action(function (array $data) {
                    $owner = Auth::user();
                    abort_unless($owner instanceof User && $owner->can('staff.manage'), 403);
                    $user = app(StaffAccounts::class)->invite($data['name'], $data['email'], $data['phone'] ?? null, StaffRole::from($data['role']), $owner);
                    Notification::make()->success()->title('Invite emailed to '.$user->email)->send();
                }),
        ];
    }
}
