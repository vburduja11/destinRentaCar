<?php

namespace App\Filament\Clusters\Settings\Pages;

use App\Filament\Clusters\Settings\SettingsCluster;
use App\Models\BusinessHour;
use App\Models\Closure as ClosedDay;
use BackedEnum;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;

/** Settings › Business hours: weekly office hours and closed days, Central Time. Rule 16 decides after-hours returns. */
class BusinessHours extends Page
{
    protected string $view = 'filament.clusters.settings.pages.business-hours';

    protected static ?string $cluster = SettingsCluster::class;

    protected static ?string $title = 'Business hours';

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    public const DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.view') ?? false;
    }

    public function getSubheading(): string
    {
        return BusinessHour::query()->exists()
            ? 'Central Time. Pickups must fall inside these hours; returns follow rule 16.'
            : 'No hours set: customers can pick any time.';
    }

    public function mount(): void
    {
        $hours = BusinessHour::query()->get()->keyBy('weekday');

        $this->formSchema()->fill([
            'days' => collect(range(0, 6))->map(fn (int $d) => [
                'weekday' => $d,
                'is_closed' => (bool) $hours->get($d)?->is_closed,
                'opens_at' => $hours->get($d)?->opens_at,
                'closes_at' => $hours->get($d)?->closes_at,
            ])->all(),
            'closures' => ClosedDay::query()->orderBy('date')->get()
                ->map(fn (ClosedDay $c) => ['date' => $c->date->toDateString(), 'reason' => $c->reason])->all(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $time = fn (string $name, string $label, int $d) => TextInput::make("days.{$d}.{$name}")->label($label)->type('time')
            ->disabled(fn (Get $get) => (bool) $get("days.{$d}.is_closed"))
            ->regex('/^([01]\d|2[0-3]):[0-5]\d$/');

        $rows = collect(range(0, 6))->map(fn (int $d) => Grid::make(4)->schema([
            TextInput::make("days.{$d}.weekday")->hidden()->default($d),
            TextInput::make("days.{$d}.label")->label('Day')->default(self::DAYS[$d])->formatStateUsing(fn () => self::DAYS[$d])->disabled()->dehydrated(false),
            Toggle::make("days.{$d}.is_closed")->label('Closed')->live()->inline(false),
            $time('opens_at', 'Opens', $d)->requiredWith("data.days.{$d}.closes_at"),
            $time('closes_at', 'Closes', $d)->requiredWith("data.days.{$d}.opens_at")
                ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $d) {
                    $opens = $get("days.{$d}.opens_at");
                    if (filled($opens) && filled($value) && $value <= $opens) {
                        $fail('Closing time must be after opening time.');
                    }
                }),
        ]))->all();

        return $schema->statePath('data')->components([
            Section::make('Every week')->description('Leave a day empty to set no hours for it. With no hours at all we are open any time.')->schema($rows),
            Section::make('Closed days')->schema([
                Repeater::make('closures')->hiddenLabel()->addActionLabel('Add closed day')->columns(2)->defaultItems(0)->schema([
                    DatePicker::make('date')->required()->distinct(),
                    TextInput::make('reason')->maxLength(120)->placeholder('Independence Day'),
                ]),
            ]),
        ]);
    }

    private function formSchema(): Schema
    {
        return $this->getSchema('form') ?? throw new \LogicException('Form schema missing.');
    }

    public function save(): void
    {
        abort_unless(auth()->user()?->can('settings.edit'), 403);
        $state = $this->formSchema()->getState();

        DB::transaction(function () use ($state) {
            BusinessHour::query()->delete();
            foreach ($state['days'] ?? [] as $d => $day) {
                $closed = (bool) ($day['is_closed'] ?? false);
                if (! $closed && blank($day['opens_at'] ?? null)) {
                    continue;
                }
                BusinessHour::create([
                    'weekday' => (int) $d,
                    'is_closed' => $closed,
                    'opens_at' => $closed ? null : $day['opens_at'],
                    'closes_at' => $closed ? null : $day['closes_at'],
                ]);
            }

            ClosedDay::query()->delete();
            foreach ($state['closures'] ?? [] as $closure) {
                ClosedDay::create(['date' => $closure['date'], 'reason' => $closure['reason'] ?? null]);
            }
        });

        Notification::make()->success()->title('Business hours saved')->send();
    }
}
