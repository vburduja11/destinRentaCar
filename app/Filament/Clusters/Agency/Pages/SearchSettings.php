<?php

namespace App\Filament\Clusters\Agency\Pages;

use App\Domain\Settings\Actions\SaveSettings;
use App\Domain\Settings\Policy;
use App\Domain\Settings\PolicyCatalog;
use App\Domain\Settings\RuleField;
use App\Filament\Clusters\Agency\AgencyPage;
use App\Filament\Clusters\Settings\Pages\BusinessDetails;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Agency › Search settings: analytics and webmaster verification, IndexNow, local business data for the
 * schema (areas, price range, coordinates, profiles), the review link and a real rating, robots/llms extras.
 * Empty fields add nothing to the site.
 */
class SearchSettings extends AgencyPage
{
    protected string $view = 'filament.agency.search-settings';

    protected static ?string $title = 'Search settings';

    protected static ?string $slug = 'search-settings';

    protected static ?int $navigationSort = 7;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    /** @var array<string, mixed> */
    public ?array $data = [];

    /** @return list<RuleField> */
    public static function fields(): array
    {
        return array_values(array_filter(PolicyCatalog::agencyFields(), fn (RuleField $f) => $f->key !== 'seo.gbp_checklist'));
    }

    public function mount(): void
    {
        $policy = app(Policy::class);
        $this->formSchema()->fill(collect(self::fields())->mapWithKeys(fn (RuleField $f) => [BusinessDetails::stateKey($f->key) => $policy->get($f->key)])->all());
    }

    public function form(Schema $schema): Schema
    {
        $f = collect(self::fields())->keyBy('key');
        $text = fn (string $key) => TextInput::make(BusinessDetails::stateKey($key))->label($f[$key]->label)->helperText($f[$key]->help)->maxLength(255);
        $area = fn (string $key, int $rows = 3) => Textarea::make(BusinessDetails::stateKey($key))->label($f[$key]->label)->helperText($f[$key]->help)->rows($rows);

        return $schema->components([
            Section::make('Analytics and verification')->columns(2)->schema([
                $text('seo.ga4_id')->regex('/^G-[A-Z0-9]{4,}$/')->validationMessages(['regex' => 'A GA4 ID looks like G-ABC123XYZ.']),
                $text('seo.google_verification')->maxLength(100),
                $text('seo.bing_verification')->maxLength(100),
                $text('seo.indexnow_key')->regex('/^[A-Za-z0-9-]{8,128}$/')->validationMessages(['regex' => '8–128 letters, numbers or dashes.'])
                    ->suffixAction(Action::make('generate')->icon(Heroicon::OutlinedArrowPath)->tooltip('Make a new key')
                        ->action(fn ($set) => $set(BusinessDetails::stateKey('seo.indexnow_key'), Str::lower(Str::random(32))))),
            ]),
            Section::make('Local business (structured data)')->description('Only true facts. Empty = worked out from the settings, or left out.')->columns(2)->schema([
                $text('seo.gbp_url')->url()->columnSpanFull(),
                $area('seo.same_as')->columnSpanFull(),
                $area('seo.area_served', 4),
                $text('seo.price_range')->maxLength(60),
                $text('seo.latitude')->numeric()->minValue(-90)->maxValue(90),
                $text('seo.longitude')->numeric()->minValue(-180)->maxValue(180),
            ]),
            Section::make('Reviews')->description('The rating shows on the site and in the schema only when both numbers are set, and only real numbers from Google.')->columns(2)->schema([
                $text('business.google_review_url')->url()->columnSpanFull(),
                $text('seo.rating_value')->numeric()->minValue(1)->maxValue(5),
                $text('seo.rating_count')->integer()->minValue(1),
            ]),
            Section::make('Pages and files')->schema([
                Toggle::make(BusinessDetails::stateKey('seo.facts_delivery_fees'))->label($f['seo.facts_delivery_fees']->label)->helperText($f['seo.facts_delivery_fees']->help),
                $area('seo.robots_extra', 3),
                $area('seo.llms_extra', 4),
            ]),
        ])->statePath('data');
    }

    public function save(): void
    {
        $state = $this->formSchema()->getState();
        $values = [];
        foreach (self::fields() as $field) {
            $v = $state[BusinessDetails::stateKey($field->key)] ?? null;
            $values[$field->key] = $field->key === 'seo.facts_delivery_fees' ? (bool) $v : (is_scalar($v) && $v !== '' ? (string) $v : null);
        }
        try {
            /** @var User $user */
            $user = auth()->user();
            app(SaveSettings::class)->handle($user, $values, self::fields(), 'agency.manage');
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $k) => ['data.'.BusinessDetails::stateKey($k) => $m])->all());
        }
        Notification::make()->success()->title('Search settings saved')->send();
    }

    private function formSchema(): Schema
    {
        return $this->getSchema('form') ?? throw new \LogicException('Form schema missing.');
    }
}
