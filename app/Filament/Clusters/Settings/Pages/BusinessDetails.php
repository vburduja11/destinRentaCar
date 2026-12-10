<?php

namespace App\Filament\Clusters\Settings\Pages;

use App\Domain\Settings\Actions\SaveSettings;
use App\Domain\Settings\Policy;
use App\Domain\Settings\PolicyCatalog;
use App\Domain\Settings\RuleField;
use App\Filament\Clusters\Settings\SettingsCluster;
use App\Models\User;
use BackedEnum;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

/** Settings › Business details: name, address, contact, number prefixes. */
class BusinessDetails extends Page
{
    protected string $view = 'filament.clusters.settings.pages.business-details';

    protected static ?string $cluster = SettingsCluster::class;

    protected static ?string $title = 'Business details';

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.view') ?? false;
    }

    public function mount(): void
    {
        $policy = app(Policy::class);

        $this->formSchema()->fill(collect(PolicyCatalog::businessFields())
            ->mapWithKeys(fn (RuleField $f) => [self::stateKey($f->key) => $policy->get($f->key)])
            ->all());
    }

    public function form(Schema $schema): Schema
    {
        $fields = collect(PolicyCatalog::businessFields())->keyBy('key');
        $input = function (string $key) use ($fields): TextInput {
            $field = $fields[$key];

            return TextInput::make(self::stateKey($key))
                ->label($field->label)
                ->helperText($field->help)
                ->maxLength(255)
                ->hint(fn (?string $state) => blank($state) && config('drc.approval_labels') ? 'Not configured' : null)
                ->hintColor('policy');
        };

        return $schema
            ->components([
                Section::make('Business')->columns(2)->schema([
                    $input('business.name')->required(),
                    $input('business.legal_name'),
                    $input('business.address_line1')->required()->columnSpanFull(),
                    $input('business.city')->required(),
                    $input('business.state')->required()->length(2),
                    $input('business.zip')->required(),
                ]),
                Section::make('Contact')->columns(2)->schema([
                    $input('business.phone')->tel()->required(),
                    $input('business.email')->email()->required(),
                    $input('business.website')->url(),
                    $input('business.whatsapp')->tel(),
                    $input('business.facebook_url')->url(),
                    $input('business.instagram_url')->url(),
                ]),
                Section::make('Website answers')->description('Shown on the FAQ and the car pages. Leave empty and the site asks people to call or text.')->schema([
                    Textarea::make(self::stateKey('site.golf_cart_rules'))->label($fields['site.golf_cart_rules']->label)->helperText($fields['site.golf_cart_rules']->help)->rows(3),
                    Textarea::make(self::stateKey('site.passenger_van_license'))->label($fields['site.passenger_van_license']->label)->helperText($fields['site.passenger_van_license']->help)->rows(3),
                ]),
                Section::make('Search and reviews')->description('Optional. Empty fields add nothing to the website.')->columns(2)->schema([
                    $input('business.google_review_url')->url()->columnSpanFull(),
                    $input('seo.ga4_id')->regex('/^G-[A-Z0-9]{4,}$/')->validationMessages(['regex' => 'A GA4 ID looks like G-ABC123XYZ.']),
                    $input('seo.google_verification')->maxLength(100),
                    $input('seo.bing_verification')->maxLength(100),
                ]),
                Section::make('Numbering')->columns(3)->schema([
                    $input('numbering.booking_prefix')->required()->maxLength(10),
                    $input('numbering.agreement_prefix')->required()->maxLength(10),
                    $input('numbering.invoice_prefix')->required()->maxLength(10),
                ]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        $state = $this->formSchema()->getState();

        $values = [];
        foreach (PolicyCatalog::businessFields() as $field) {
            $values[$field->key] = $state[self::stateKey($field->key)] ?? null;
        }

        try {
            /** @var User $user */
            $user = auth()->user();
            app(SaveSettings::class)->handle($user, $values);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())
                ->mapWithKeys(fn (array $messages, string $key) => ['data.'.self::stateKey($key) => $messages])
                ->all());
        }

        Notification::make()->success()->title('Business details saved')->send();
    }

    private function formSchema(): Schema
    {
        return $this->getSchema('form') ?? throw new \LogicException('Form schema missing.');
    }

    /** Filament state paths treat dots as nesting, so business.name becomes business__name. */
    public static function stateKey(string $key): string
    {
        return str_replace('.', '__', $key);
    }
}
