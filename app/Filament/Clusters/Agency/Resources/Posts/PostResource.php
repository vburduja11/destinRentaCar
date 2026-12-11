<?php

namespace App\Filament\Clusters\Agency\Resources\Posts;

use App\Domain\Agency\InternalLinks;
use App\Domain\Site\Seo\DirectAnswers;
use App\Filament\Clusters\Agency\AgencyCluster;
use App\Filament\Clusters\Agency\Resources\Posts\Pages\CreatePost;
use App\Filament\Clusters\Agency\Resources\Posts\Pages\EditPost;
use App\Filament\Clusters\Agency\Resources\Posts\Pages\ListPosts;
use App\Models\Author;
use App\Models\Post;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * Agency › Content: guides (/guides/{slug}) and content pages (/{slug}) in markdown, with the direct answer,
 * FAQ blocks, a real author, dates and internal-link suggestions. Draft until "Publish on" is set. Publishing
 * adds the post to the sitemap and llms-full.txt and pings IndexNow (PostObserver).
 */
class PostResource extends Resource
{
    protected static ?string $model = Post::class;

    protected static ?string $cluster = AgencyCluster::class;

    protected static ?string $slug = 'posts';

    protected static ?string $navigationLabel = 'Guides & pages';

    protected static ?string $modelLabel = 'guide or page';

    protected static ?string $pluralModelLabel = 'guides and pages';

    protected static ?int $navigationSort = 5;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNewspaper;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('agency.manage') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        $count = fn (?string $s, int $max) => new HtmlString(mb_strlen((string) $s).' / '.$max.' characters');

        return $schema->columns(3)->components([
            Section::make('Content')->columnSpan(2)->schema([
                Select::make('type')->options([Post::GUIDE => 'Guide (/guides/…)', Post::PAGE => 'Page (/…)'])->default(Post::GUIDE)->required()->live(),
                TextInput::make('title')->required()->maxLength(160)->live(onBlur: true)
                    ->afterStateUpdated(fn (Get $get, Set $set, ?string $state) => blank($get('slug')) ? $set('slug', Str::slug((string) $state)) : null),
                TextInput::make('slug')->required()->maxLength(160)->unique(ignoreRecord: true)
                    ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')->validationMessages(['regex' => 'Lowercase letters, numbers and dashes only.'])
                    ->prefix(fn (Get $get) => $get('type') === Post::PAGE ? url('/').'/' : url('/guides').'/'),
                Textarea::make('answer')->label('Direct answer (40–60 words)')->rows(3)->maxLength(600)->live(debounce: 600)
                    ->helperText(fn (?string $state) => DirectAnswers::words((string) $state).' words. The first thing on the page: what Google and AI assistants quote. Facts only.'),
                MarkdownEditor::make('body')->label('Text (markdown)')->live(debounce: 1500)
                    ->helperText('Use question-style headings: ## How far is VPS from Destin?')
                    ->toolbarButtons(['heading', 'bold', 'italic', 'link', 'bulletList', 'orderedList', 'blockquote', 'table', 'undo', 'redo']),
                Placeholder::make('links')->label('Internal-link suggestions')
                    ->content(function (Get $get, ?Post $record) {
                        $found = app(InternalLinks::class)->suggest((string) $get('body').' '.$get('answer'), $record);
                        if ($found === []) {
                            return 'No suggestions: the text links every page it mentions, or mentions none.';
                        }

                        return new HtmlString('<ul class="flex flex-col gap-1">'.collect($found)->map(fn ($s) => '<li>“'.e($s['word']).'” → <code class="select-all">['.e($s['label']).']('.e($s['path']).')</code></li>')->join('').'</ul>');
                    }),
                Repeater::make('faqs')->label('FAQ blocks')->schema([
                    TextInput::make('question')->required()->maxLength(200),
                    Textarea::make('answer')->required()->rows(2)->maxLength(1000),
                ])->collapsible()->itemLabel(fn (array $state) => $state['question'] ?? null)->addActionLabel('Add a question')->defaultItems(0),
            ]),
            Section::make('Publishing')->columnSpan(1)->schema([
                Select::make('author_id')->label('Author')->options(fn () => Author::query()->orderBy('name')->pluck('name', 'id'))
                    ->required(fn (Get $get) => filled($get('published_at')) && $get('type') === Post::GUIDE)
                    ->validationMessages(['required' => 'A guide needs a real author before it is published (Agency › Authors).'])
                    ->helperText('A real person, with a bio page.'),
                DateTimePicker::make('published_at')->label('Publish on')->seconds(false)->timezone('America/Chicago')->helperText('Empty = draft (not on the site).'),
                DateTimePicker::make('content_updated_at')->label('Last updated')->seconds(false)->timezone('America/Chicago')->helperText('Set when the facts change. Shown on the page.'),
                TextInput::make('target_keyword')->maxLength(160)->helperText('From docs/SEO-CONTENT-PLAN.md.'),
                TextInput::make('meta_title')->maxLength(70)->live(onBlur: true)->helperText(fn (?string $state) => $count($state, 60).'. Empty = the title.'),
                Textarea::make('meta_description')->rows(3)->maxLength(200)->live(onBlur: true)->helperText(fn (?string $state) => $count($state, 155).'. Empty = the direct answer.'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('title')->weight('medium')->searchable()->description(fn (Post $p) => parse_url($p->url(), PHP_URL_PATH)),
                TextColumn::make('type')->formatStateUsing(fn (string $state) => $state === Post::PAGE ? 'Page' : 'Guide'),
                TextColumn::make('status')->state(fn (Post $p) => $p->isPublished() ? 'Published' : ($p->published_at ? 'Scheduled' : 'Draft'))->badge()
                    ->color(fn (string $state) => match ($state) {
                        'Published' => 'success', 'Scheduled' => 'info', default => 'gray'
                    }),
                TextColumn::make('author.name')->label('Author')->placeholder('—'),
                TextColumn::make('updated_at')->label('Edited')->since(),
            ])
            ->filters([SelectFilter::make('type')->options([Post::GUIDE => 'Guides', Post::PAGE => 'Pages'])])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPosts::route('/'),
            'create' => CreatePost::route('/create'),
            'edit' => EditPost::route('/{record}/edit'),
        ];
    }
}
