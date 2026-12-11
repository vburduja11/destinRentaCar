<?php

namespace App\Filament\Clusters\Agency\Resources\Authors;

use App\Filament\Clusters\Agency\AgencyCluster;
use App\Filament\Clusters\Agency\Resources\Authors\Pages\CreateAuthor;
use App\Filament\Clusters\Agency\Resources\Authors\Pages\EditAuthor;
use App\Filament\Clusters\Agency\Resources\Authors\Pages\ListAuthors;
use App\Models\Author;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

/** Agency › Authors (E-E-A-T): real people who write guides, each with a public bio page /authors/{slug}. */
class AuthorResource extends Resource
{
    protected static ?string $model = Author::class;

    protected static ?string $cluster = AgencyCluster::class;

    protected static ?string $slug = 'authors';

    protected static ?int $navigationSort = 6;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserCircle;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('agency.manage') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Author')->columns(2)->description('A real person only: the name, role and bio readers and Google can check.')->schema([
                TextInput::make('name')->required()->maxLength(120)->live(onBlur: true)
                    ->afterStateUpdated(fn (Get $get, Set $set, ?string $state) => blank($get('slug')) ? $set('slug', Str::slug((string) $state)) : null),
                TextInput::make('slug')->required()->maxLength(120)->unique(ignoreRecord: true)->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')->prefix(url('/authors').'/'),
                TextInput::make('job_title')->label('Role')->maxLength(120)->placeholder('Owner, Destin Rent A Car'),
                FileUpload::make('photo_path')->label('Photo')->image()->disk('public')->directory('authors')->maxSize(2048)->imageResizeTargetWidth('400'),
                MarkdownEditor::make('bio')->columnSpanFull()->toolbarButtons(['bold', 'italic', 'link', 'bulletList']),
                TagsInput::make('same_as')->label('Profiles (LinkedIn, etc.)')->placeholder('https://…')->columnSpanFull()
                    ->nestedRecursiveRules(['url']),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->weight('medium')->description(fn (Author $a) => $a->job_title),
            TextColumn::make('posts_count')->counts('posts')->label('Guides'),
        ])->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAuthors::route('/'),
            'create' => CreateAuthor::route('/create'),
            'edit' => EditAuthor::route('/{record}/edit'),
        ];
    }
}
