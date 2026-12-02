<?php

declare(strict_types=1);

namespace App\Filament\Resources\Content;

use App\Domain\Catalog\Support\SlugGenerator;
use App\Domain\Content\Actions\SaveContentAction;
use App\Domain\Content\Models\Post;
use App\Domain\Content\Models\PostCategory;
use App\Domain\Content\Models\PostTag;
use App\Filament\Support\Admin;
use App\Filament\Support\NavigationGroup;
use App\Support\Auth\Permissions;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Blog yazıları. Yayın tarihi boş = taslak, ileri tarih = zamanlanmış. */
class PostResource extends Resource
{
    protected static ?string $model = Post::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNewspaper;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Content;

    protected static ?int $navigationSort = 20;

    protected static ?string $modelLabel = 'Blog yazısı';

    protected static ?string $pluralModelLabel = 'Blog';

    protected static ?string $slug = 'blog';

    public static function canViewAny(): bool
    {
        return (bool) Admin::user()?->can(Permissions::ManageContent->value);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->columnSpanFull()->schema([
                TextInput::make('title')->label('Başlık')->required()->maxLength(200)->columnSpanFull(),
                TextInput::make('slug')->label('Adres')->prefix('/blog/')->maxLength(160)->regex('/^[a-z0-9-]*$/'),
                Select::make('post_category_id')->label('Kategori')
                    ->options(fn (): array => PostCategory::query()->orderBy('sort_order')->get()->mapWithKeys(fn (PostCategory $c): array => [$c->id => (string) $c->getTranslation('name', 'tr')])->all())
                    ->createOptionForm([TextInput::make('name')->label('Ad')->required()->maxLength(80)])
                    ->createOptionUsing(fn (array $data): int => PostCategory::query()->create(['name' => $data['name'], 'slug' => SlugGenerator::unique($data['name'], PostCategory::class)])->id),
                DateTimePicker::make('published_at')->label('Yayın tarihi')->seconds(false)->helperText('Boş = taslak. İleri tarih = o anda yayınlanır.'),
                Toggle::make('is_featured')->label('Öne çıkan')->inline(false),
                TagsInput::make('tags')->label('Etiketler')->columnSpanFull()->reorderable(false)
                    ->suggestions(fn (): array => PostTag::query()->orderBy('name')->limit(200)->pluck('name')->all())
                    ->helperText('En fazla '.SaveContentAction::MAX_TAGS.' etiket. Enter ile ekleyin; aynı yazılan etiketler birleşir.'),
                Textarea::make('excerpt')->label('Özet')->rows(2)->maxLength(400)->columnSpanFull(),
                SpatieMediaLibraryFileUpload::make('cover')->label('Kapak görseli')->collection('cover')->image()
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(8192)->columnSpanFull(),
                RichEditor::make('body')->label('İçerik')->columnSpanFull()
                    ->toolbarButtons(['bold', 'italic', 'underline', 'link', 'h2', 'h3', 'bulletList', 'orderedList', 'blockquote']),
            ]),
            Section::make('Arama motoru')->columns(2)->columnSpanFull()->collapsed()->schema([
                TextInput::make('meta_title')->label('Meta başlık')->maxLength(70),
                Textarea::make('meta_description')->label('Meta açıklama')->rows(2)->maxLength(170),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $save = fn (?Post $record, array $data): Post => resolve(SaveContentAction::class)->post($record, $data, Admin::id());

        return $table->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('category'))
            ->columns([
                TextColumn::make('title')->label('Başlık')->searchable()->limit(60),
                TextColumn::make('category.name')->label('Kategori')->placeholder('—'),
                TextColumn::make('published_at')->label('Yayın')->dateTime('d.m.Y H:i')->placeholder('Taslak')->sortable(),
                IconColumn::make('is_featured')->label('Öne çıkan')->boolean(),
            ])
            ->recordActions([
                EditAction::make()
                    ->mutateRecordDataUsing(fn (Post $record, array $data): array => [...$data, 'tags' => $record->tags()->pluck('name')->all()])
                    ->using(fn (Post $record, array $data): Post => $save($record, $data)),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManagePosts::route('/')];
    }
}
