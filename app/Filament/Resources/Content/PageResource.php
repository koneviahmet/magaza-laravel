<?php

declare(strict_types=1);

namespace App\Filament\Resources\Content;

use App\Domain\Content\Actions\SaveContentAction;
use App\Domain\Content\Models\Page;
use App\Filament\Support\Admin;
use App\Filament\Support\NavigationGroup;
use App\Support\Auth\Permissions;
use App\Support\Theme\ThemeManager;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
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
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Statik sayfalar. Kaydetme SaveContentAction ile (HTML temizleme, slug, otomatik 301). */
class PageResource extends Resource
{
    protected static ?string $model = Page::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Content;

    protected static ?int $navigationSort = 10;

    protected static ?string $modelLabel = 'Sayfa';

    protected static ?string $pluralModelLabel = 'Sayfalar';

    protected static ?string $slug = 'sayfalar';

    public static function canViewAny(): bool
    {
        return (bool) Admin::user()?->can(Permissions::ManageContent->value);
    }

    public static function canDelete(Model $record): bool
    {
        /** @var Page $record */
        return self::canViewAny() && ! $record->is_system;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->columnSpanFull()->schema([
                TextInput::make('title')->label('Başlık')->required()->maxLength(160),
                TextInput::make('slug')->label('Adres')->prefix('/sayfa/')->maxLength(120)->regex('/^[a-z0-9-]*$/')
                    ->helperText('Boş bırakılırsa başlıktan üretilir. Değişirse eski adres otomatik yönlenir.'),
                Select::make('template')->label('Şablon')
                    ->options(fn (): array => ['default' => 'Standart', 'contact' => 'İletişim (form ile)', ...resolve(ThemeManager::class)->templates('page')])
                    ->default('default')->required()->helperText('Etkin temanın sunduğu şablonlar listelenir.'),
                Toggle::make('is_published')->label('Yayında')->inline(false),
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
        $save = fn (?Page $record, array $data): Page => resolve(SaveContentAction::class)->page($record, $data);

        return $table->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('title')->label('Başlık')->searchable(),
                TextColumn::make('slug')->label('Adres')->prefix('/sayfa/')->color('gray'),
                IconColumn::make('is_published')->label('Yayında')->boolean(),
                TextColumn::make('updated_at')->label('Güncellendi')->since(),
            ])
            ->recordActions([
                Action::make('view')->label('Gör')->icon(Heroicon::OutlinedEye)->url(fn (Page $record): string => $record->url(), true)->visible(fn (Page $record): bool => $record->is_published),
                EditAction::make()->using(fn (Page $record, array $data): Page => $save($record, $data)),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManagePages::route('/')];
    }
}
