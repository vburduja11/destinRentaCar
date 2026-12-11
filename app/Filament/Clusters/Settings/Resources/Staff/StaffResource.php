<?php

namespace App\Filament\Clusters\Settings\Resources\Staff;

use App\Domain\Staff\StaffAccounts;
use App\Enums\StaffRole;
use App\Filament\Clusters\Settings\Resources\Staff\Pages\ListStaff;
use App\Filament\Clusters\Settings\SettingsCluster;
use App\Models\User;
use App\Support\LocalTime;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/** Settings › Staff (Notion I4): Owner only. Invite, role, deactivate, reset two-step login. */
class StaffResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $cluster = SettingsCluster::class;

    protected static ?string $navigationLabel = 'Staff';

    protected static ?string $modelLabel = 'staff member';

    protected static ?string $pluralModelLabel = 'staff';

    protected static ?string $slug = 'staff';

    protected static ?int $navigationSort = 20;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    public static function canAccess(): bool
    {
        return Auth::user()?->can('staff.manage') ?? false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('roles')->whereHas('roles')
            ->whereDoesntHave('roles', fn ($q) => $q->where('name', StaffRole::Agency->value)); // the agency is not the owner's to manage
    }

    /** @return array<string, string> */
    public static function roleOptions(): array
    {
        return collect(StaffRole::assignable())->mapWithKeys(fn (StaffRole $r) => [$r->value => $r->value])->all();
    }

    private static function owner(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->can('staff.manage'), 403);

        return $user;
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('name')->paginated(false)
            ->columns([
                TextColumn::make('name')->weight('medium')->description(fn (User $u) => $u->email)->searchable(['name', 'email']),
                TextColumn::make('role')->state(fn (User $u) => $u->roles->pluck('name')->join(', ')),
                TextColumn::make('mfa')->label('Two-step login')->state(fn (User $u) => $u->getAppAuthenticationSecret() ? 'On' : 'Off')
                    ->badge()->color(fn (string $state) => $state === 'On' ? 'success' : 'gray'),
                TextColumn::make('last_login_at')->label('Last login')->state(fn (User $u) => $u->last_login_at ? LocalTime::format($u->last_login_at, 'M j, g:i A') : 'Never'),
                TextColumn::make('is_active')->label('Status')->badge()->state(fn (User $u) => $u->is_active ? 'Active' : 'Deactivated')
                    ->color(fn (string $state) => $state === 'Active' ? 'success' : 'danger'),
            ])
            ->recordActions([
                Action::make('role')->label('Change role')->icon(Heroicon::OutlinedUserCircle)
                    ->fillForm(fn (User $u) => ['role' => $u->getRoleNames()->first()])
                    ->schema([Select::make('role')->options(self::roleOptions())->required()])
                    ->action(function (User $record, array $data) {
                        app(StaffAccounts::class)->changeRole($record, StaffRole::from($data['role']), self::owner());
                        Notification::make()->success()->title('Role changed')->send();
                    }),
                Action::make('resetMfa')->label('Reset two-step login')->icon(Heroicon::OutlinedDevicePhoneMobile)
                    ->visible(fn (User $u) => $u->getAppAuthenticationSecret() !== null)
                    ->requiresConfirmation()->modalDescription('Use this when they lost their phone. They set up the authenticator again at their next login.')
                    ->action(function (User $record) {
                        app(StaffAccounts::class)->resetMfa($record, self::owner());
                        Notification::make()->success()->title('Two-step login reset for '.$record->name)->send();
                    }),
                Action::make('deactivate')->label('Deactivate')->icon(Heroicon::OutlinedNoSymbol)->color('danger')
                    ->visible(fn (User $u) => $u->is_active)->requiresConfirmation()
                    ->modalDescription('They are signed out and cannot log in. Their name stays on bookings and history.')
                    ->action(function (User $record) {
                        app(StaffAccounts::class)->deactivate($record, self::owner());
                        Notification::make()->success()->title($record->name.' deactivated')->send();
                    }),
                Action::make('reactivate')->label('Reactivate')->icon(Heroicon::OutlinedArrowPath)
                    ->visible(fn (User $u) => ! $u->is_active)->requiresConfirmation()
                    ->action(fn (User $record) => app(StaffAccounts::class)->reactivate($record, self::owner())),
                Action::make('sendLink')->label('Send password link')->icon(Heroicon::OutlinedEnvelope)
                    ->visible(fn (User $u) => $u->is_active)->requiresConfirmation()
                    ->action(function (User $record) {
                        app(StaffAccounts::class)->sendPasswordLink($record);
                        Notification::make()->success()->title('Password link emailed to '.$record->email)->send();
                    }),
            ]);
    }

    /** @return list<Component|Field> */
    public static function inviteForm(): array
    {
        return [
            TextInput::make('name')->required()->maxLength(120),
            TextInput::make('email')->email()->required()->maxLength(190)->unique(User::class, 'email'),
            TextInput::make('phone')->tel()->maxLength(40),
            Select::make('role')->options(self::roleOptions())->required()->default(StaffRole::CounterStaff->value),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ListStaff::route('/')];
    }
}
