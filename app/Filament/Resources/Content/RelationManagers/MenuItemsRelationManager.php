<?php

declare(strict_types=1);

namespace App\Filament\Resources\Content\RelationManagers;

use App\Domain\Catalog\Models\Category;
use App\Domain\Content\Models\MenuItem;
use App\Domain\Content\Models\Page;
use App\Domain\Content\Models\Post;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Menü bağlantıları. Dış adresler yalnızca https:// veya site içi (/...) olabilir. */
class MenuItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'items';

    protected static ?string $title = 'Bağlantılar';

    public function form(Schema $schema): Schema
    {
        $is = fn (Get $get, string $type): bool => $get('link_type') === $type;
        $menuId = $this->getOwnerRecord()->getKey();

        return $schema->columns(2)->components([
            TextInput::make('label')->label('Etiket')->required()->maxLength(80),
            Select::make('parent_id')->label('Üst bağlantı (alt menü için)')->placeholder('— Üst seviye —')
                ->options(fn (?MenuItem $record): array => MenuItem::query()->where('menu_id', $menuId)->whereNull('parent_id')
                    ->when($record, fn ($q) => $q->whereKeyNot($record->id))->get()
                    ->mapWithKeys(fn (MenuItem $i): array => [$i->id => (string) $i->getTranslation('label', 'tr')])->all()),
            Select::make('link_type')->label('Bağlantı türü')->options(MenuItem::LINK_TYPES)->required()->live()->default('category'),
            Select::make('linkable_id')->label('Hedef')->required()->searchable()
                ->visible(fn (Get $get): bool => in_array($get('link_type'), ['category', 'page', 'post'], true))
                ->options(fn (Get $get): array => match ($get('link_type')) {
                    'category' => Category::query()->orderBy('_lft')->get()->mapWithKeys(fn (Category $c): array => [$c->id => (string) $c->getTranslation('name', 'tr')])->all(),
                    'page' => Page::query()->get()->mapWithKeys(fn (Page $p): array => [$p->id => (string) $p->getTranslation('title', 'tr')])->all(),
                    'post' => Post::query()->latest('id')->limit(200)->get()->mapWithKeys(fn (Post $p): array => [$p->id => (string) $p->getTranslation('title', 'tr')])->all(),
                    default => [],
                }),
            Select::make('route_name')->label('Sayfa')->options(MenuItem::ROUTES)->required()->visible(fn (Get $get): bool => $is($get, 'route')),
            TextInput::make('url')->label('Adres')->required()->maxLength(500)->visible(fn (Get $get): bool => $is($get, 'url'))
                ->rule(fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail): void {
                    if (MenuItem::safeUrl((string) $value) === null) {
                        $fail('Adres https:// ile ya da / ile başlamalı.');
                    }
                })->placeholder('https://… veya /kategori/…'),
            TextInput::make('sort_order')->label('Sıra')->integer()->default(0),
            Toggle::make('open_in_new_tab')->label('Yeni sekmede aç')->inline(false),
            Toggle::make('is_active')->label('Aktif')->default(true)->inline(false),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->defaultSort('sort_order')->reorderable('sort_order')
            ->modifyQueryUsing(fn ($query) => $query->with('menu'))
            ->columns([
                TextColumn::make('label')->label('Etiket')
                    ->formatStateUsing(fn (MenuItem $record, $state): string => ($record->parent_id ? '— ' : '').$state),
                TextColumn::make('link_type')->label('Tür')->formatStateUsing(fn (string $state): string => MenuItem::LINK_TYPES[$state] ?? $state)->badge(),
                TextColumn::make('target')->label('Hedef')->state(fn (MenuItem $record): string => $record->resolveUrl() ?? '— (yayında değil)')->color('gray'),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->headerActions([CreateAction::make()])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
