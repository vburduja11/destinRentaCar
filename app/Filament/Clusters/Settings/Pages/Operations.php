<?php

namespace App\Filament\Clusters\Settings\Pages;

use App\Domain\Settings\Actions\SaveSettings;
use App\Domain\Settings\Policy;
use App\Domain\Settings\PolicyCatalog;
use App\Domain\Settings\RuleField;
use App\Filament\Clusters\Settings\SettingsCluster;
use App\Mail\SmtpTest;
use App\Models\User;
use BackedEnum;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/** Settings › Operations (QA item 14): pay link timing, the inspection checklist and an SMTP test send. */
class Operations extends Page
{
    protected string $view = 'filament.clusters.settings.pages.operations';

    protected static ?string $cluster = SettingsCluster::class;

    protected static ?string $title = 'Operations';

    protected static ?int $navigationSort = 3;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWrenchScrewdriver;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.view') ?? false;
    }

    public function mount(): void
    {
        $policy = app(Policy::class);
        $this->formSchema()->fill(collect(PolicyCatalog::operationsFields())
            ->mapWithKeys(fn (RuleField $f) => [BusinessDetails::stateKey($f->key) => $policy->get($f->key)])->all());
    }

    public function form(Schema $schema): Schema
    {
        $f = collect(PolicyCatalog::operationsFields())->keyBy('key');

        return $schema->components([
            Section::make('Emailed links')->schema([
                TextInput::make('booking__pay_link_hours')->label($f['booking.pay_link_hours']->label)->helperText($f['booking.pay_link_hours']->help)
                    ->numeric()->integer()->minValue(1)->maxValue(168)->suffix('hours')->required(),
            ]),
            Section::make('Inspection checklist')->columns(2)->schema([
                CheckboxList::make('inspections__checks')->label($f['inspections.checks']->label)->helperText($f['inspections.checks']->help)
                    ->options($f['inspections.checks']->options)->required()->minItems(1)->bulkToggleable(),
                CheckboxList::make('inspections__areas')->label($f['inspections.areas']->label)->helperText($f['inspections.areas']->help)
                    ->options($f['inspections.areas']->options)->required()->minItems(1)->bulkToggleable(),
            ]),
        ])->statePath('data');
    }

    public function save(): void
    {
        abort_unless(auth()->user()?->can('settings.edit'), 403);
        $state = $this->formSchema()->getState();
        $values = [];
        foreach (PolicyCatalog::operationsFields() as $field) {
            $value = $state[BusinessDetails::stateKey($field->key)] ?? null;
            $values[$field->key] = $field->key === 'booking.pay_link_hours' && $value !== null ? (int) $value : (is_array($value) ? array_values($value) : $value);
        }
        try {
            /** @var User $user */
            $user = Auth::user();
            app(SaveSettings::class)->handle($user, $values, PolicyCatalog::operationsFields());
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())
                ->mapWithKeys(fn (array $m, string $key) => ['data.'.BusinessDetails::stateKey($key) => $m])->all());
        }
        app(Policy::class)->flush();
        Notification::make()->success()->title('Operations settings saved')->send();
    }

    /** Sends a test email to the signed-in staff member over the configured mailer (SMTP in production). */
    public function sendTestEmail(): void
    {
        abort_unless(auth()->user()?->can('settings.edit'), 403);
        /** @var User $user */
        $user = Auth::user();
        try {
            Mail::to($user->email)->send(new SmtpTest);
        } catch (\Throwable $e) {
            Notification::make()->danger()->title('The test email was not sent')->body(mb_substr($e->getMessage(), 0, 300))->persistent()->send();

            return;
        }
        activity()->causedBy($user)->withProperties(['mailer' => config('mail.default')])->log('SMTP test email sent');
        Notification::make()->success()->title('Test email sent to '.$user->email)->body('Check the inbox (and spam) in a minute.')->send();
    }

    private function formSchema(): Schema
    {
        return $this->getSchema('form') ?? throw new \LogicException('Form schema missing.');
    }
}
