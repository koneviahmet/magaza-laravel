<?php

declare(strict_types=1);

namespace App\Filament\Clusters\Settings\Pages;

use App\Domain\Content\Actions\UpdateThemeSettingsAction;
use App\Filament\Support\Admin;
use App\Settings\ThemeSettings;
use App\Support\Theme\Theme;
use App\Support\Theme\ThemeManager;
use App\Support\Theme\ThemePreview;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * Tema seçimi, tema ayarları (renk, yazı tipi, düzen) ve ana sayfa bölümleri.
 * Kaydetme UpdateThemeSettingsAction'dan geçer (beyaz liste + revision).
 */
class ManageTheme extends StoreSettingsPage
{
    protected static string $settings = ThemeSettings::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPaintBrush;

    protected static ?string $navigationLabel = 'Tema';

    protected static ?string $title = 'Tema ve görünüm';

    protected static ?string $slug = 'tema';

    protected static ?int $navigationSort = 2;

    protected function fillForm(): void
    {
        $this->form->fill($this->stateFor(resolve(ThemeManager::class)->active()->slug));
    }

    /** @return array<string, mixed> */
    private function stateFor(string $slug): array
    {
        $manager = resolve(ThemeManager::class);
        $theme = $manager->repository()->find($slug) ?? $manager->active();
        $stored = $manager->storedValues($theme->slug);

        $values = [];
        foreach ($manager->settingGroups($theme) as $group => $def) {
            foreach ($def['fields'] as $key => $field) {
                $values[$group][$key] = $stored["{$group}.{$key}"] ?? $field['default'] ?? null;
            }
        }

        $layout = resolve(ThemeSettings::class)->layouts[$theme->slug] ?? null;
        if (! is_array($layout)) {
            $previous = $manager->override();
            $manager->activate($theme->slug);
            $layout = $manager->homeLayout();
            $manager->activate($previous);
        }

        return [
            'theme' => $theme->slug,
            'values' => $values,
            'layout' => array_map(fn (array $s): array => ['type' => $s['type'], 'data' => $s['settings'] ?? []], $layout),
        ];
    }

    public function form(Schema $schema): Schema
    {
        $manager = resolve(ThemeManager::class);
        $selected = $manager->repository()->find($this->data['theme'] ?? null) ?? $manager->active();
        $fonts = $manager->fonts($selected);

        return $schema->components([
            Section::make('Tema')->columnSpanFull()->schema([
                Select::make('theme')->label('Aktif tema')->required()->live()
                    ->options(collect($manager->repository()->all())->mapWithKeys(fn (Theme $t): array => [$t->slug => $t->name.' — '.$t->description()])->all())
                    ->afterStateUpdated(function (?string $state, Set $set): void {
                        $fresh = $this->stateFor((string) $state);
                        $set('values', $fresh['values']);
                        $set('layout', $fresh['layout']);
                    })
                    ->helperText('Kaydettiğinizde mağaza bu temayla açılır. Her temanın ayarları ayrı saklanır.'),
            ]),
            ...collect($manager->settingGroups($selected))
                ->map(fn (array $def, string $group): Section => Section::make($def['label'])->columns(3)->columnSpanFull()->collapsible()
                    ->schema(collect($def['fields'])->map(fn (array $field, string $key): mixed => $this->field("values.{$group}.{$key}", $field, $fonts))->values()->all()))
                ->values()->all(),
            Section::make('Ana sayfa bölümleri')->columnSpanFull()->collapsible()
                ->description('Bölümleri sürükleyerek sıralayın, ekleyin veya kaldırın.')
                ->schema([
                    Builder::make('layout')->hiddenLabel()->reorderable()->collapsible()->blockNumbers(false)
                        ->blocks(fn (Get $get): array => $this->blocks((string) $get('theme'))),
                ]),
        ]);
    }

    /**
     * @param  array<string, mixed>  $field
     * @param  list<string>  $fonts
     */
    private function field(string $name, array $field, array $fonts): mixed
    {
        $label = (string) ($field['label'] ?? $name);

        return match ($field['type']) {
            'color' => ColorPicker::make($name)->label($label)->regex('/^#[0-9a-fA-F]{6}$/'),
            'font' => Select::make($name)->label($label)->options(array_combine($fonts, $fonts))->selectablePlaceholder(false),
            'select' => Select::make($name)->label($label)->options(array_combine(array_map(strval(...), $field['options']), array_map($this->optionLabel(...), $field['options'])))->selectablePlaceholder(false),
            'range' => TextInput::make($name)->label($label)->numeric()->minValue($field['min'])->maxValue($field['max'])->suffix($field['unit'] ?? null),
            'toggle' => Toggle::make($name)->label($label)->inline(false),
            default => TextInput::make($name)->label($label)->maxLength(500)->columnSpan(2),
        };
    }

    private function optionLabel(mixed $option): string
    {
        return match ((string) $option) {
            'none' => 'Yok', 'sm' => 'Az', 'md' => 'Orta', 'lg' => 'Çok',
            'left' => 'Solda', 'centered' => 'Ortada',
            default => (string) $option,
        };
    }

    /** @return list<Block> */
    private function blocks(string $slug): array
    {
        $manager = resolve(ThemeManager::class);
        $previous = $manager->override();
        $manager->activate($slug);
        $types = $manager->homeSectionTypes();
        $manager->activate($previous);

        $title = fn (string $default): TextInput => TextInput::make('title')->label('Başlık')->maxLength(120)->placeholder($default);
        $limit = TextInput::make('limit')->label('Ürün sayısı')->integer()->minValue(1)->maxValue(24)->default(8);

        $all = [
            'hero' => Block::make('hero')->label('Karşılama (hero)')->icon(Heroicon::OutlinedSparkles)->columns(2)->schema([
                $title('Mağaza adı'),
                TextInput::make('subtitle')->label('Alt başlık')->maxLength(200),
                TextInput::make('button_text')->label('Buton yazısı')->maxLength(40),
                TextInput::make('button_url')->label('Buton bağlantısı')->maxLength(255)->placeholder('/ara')
                    ->rule('regex:#^(/(?!/)|https://)#')->validationMessages(['regex' => 'Site içi (/...) veya https:// ile başlamalı.']),
            ]),
            'usp' => Block::make('usp')->label('Güven unsurları')->icon(Heroicon::OutlinedShieldCheck)->schema([]),
            'category-showcase' => Block::make('category-showcase')->label('Kategori vitrini')->icon(Heroicon::OutlinedSquares2x2)->columns(2)->schema([$title('Kategoriler'), $limit]),
            'featured-products' => Block::make('featured-products')->label('Öne çıkan ürünler')->icon(Heroicon::OutlinedStar)->columns(2)->schema([$title('Öne çıkanlar'), $limit]),
            'new-products' => Block::make('new-products')->label('Yeni gelenler')->icon(Heroicon::OutlinedClock)->columns(2)->schema([$title('Yeni gelenler'), $limit]),
            'rich-text' => Block::make('rich-text')->label('Metin')->icon(Heroicon::OutlinedDocumentText)->schema([$title(''), Textarea::make('text')->label('Metin')->rows(4)->maxLength(2000)]),
        ];

        return array_values(array_intersect_key($all, array_flip($types)));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('preview')->label('Canlı önizleme')->icon(Heroicon::OutlinedEye)->color('gray')
                ->action(function (): void {
                    $raw = $this->form->getRawState();
                    $state = is_array($raw) ? $raw : $raw->toArray();
                    $values = [];
                    foreach ((array) ($state['values'] ?? []) as $group => $fields) {
                        foreach ((array) $fields as $key => $value) {
                            $values["{$group}.{$key}"] = is_string($value) && is_numeric($value) && ! str_starts_with($value, '#') ? $value + 0 : $value;
                        }
                    }
                    $slug = (string) ($state['theme'] ?? resolve(ThemeManager::class)->active()->slug);
                    $user = Admin::user() ?? abort(403);
                    $url = ThemePreview::start($user, $slug, resolve(UpdateThemeSettingsAction::class)->cleanValues($slug, $values));
                    $this->js('window.open('.json_encode($url).', "_blank", "noopener")');
                }),
        ];
    }

    public function save(): void
    {
        $state = $this->form->getState();

        $values = [];
        foreach ((array) ($state['values'] ?? []) as $group => $fields) {
            foreach ((array) $fields as $key => $value) {
                $values["{$group}.{$key}"] = is_string($value) && is_numeric($value) && ! str_starts_with($value, '#') ? $value + 0 : $value;
            }
        }

        $layout = array_map(fn (array $b): array => ['type' => (string) $b['type'], 'settings' => (array) ($b['data'] ?? [])], array_values((array) ($state['layout'] ?? [])));

        resolve(UpdateThemeSettingsAction::class)->handle((string) $state['theme'], $values, $layout, Admin::user(), activate: true);

        Notification::make()->title('Tema kaydedildi')->body('Mağazayı yenileyerek değişiklikleri görebilirsiniz.')->success()->send();
    }
}
