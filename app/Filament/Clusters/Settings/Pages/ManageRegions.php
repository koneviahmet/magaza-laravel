<?php

declare(strict_types=1);

namespace App\Filament\Clusters\Settings\Pages;

use App\Domain\Content\Actions\UpdateThemeRegionsAction;
use App\Filament\Clusters\Settings\SettingsCluster;
use App\Filament\Support\Admin;
use App\Filament\Support\SchemaFields;
use App\Support\Auth\Permissions;
use App\Support\Auth\Roles;
use App\Support\Blocks\BlockDefinition;
use App\Support\Blocks\BlockRegistry;
use App\Support\Theme\ThemeManager;
use BackedEnum;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use InvalidArgumentException;

/**
 * Görünüm → Bölgeler ve bloklar (Faz 21.7): etkin temanın bölgelerine sürükle-bırak blok yerleşimi (WordPress bileşen alanları).
 * Blok formları block.json alan şemasından üretilir; kayıt UpdateThemeRegionsAction'dan geçer.
 *
 * @property-read Schema $form
 */
class ManageRegions extends Page
{
    protected static ?string $cluster = SettingsCluster::class;

    protected string $view = 'filament.pages.manage-regions';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static ?string $navigationLabel = 'Bölgeler ve bloklar';

    protected static ?string $title = 'Bölgeler ve bloklar';

    protected static ?string $slug = 'bolgeler';

    protected static ?int $navigationSort = 3;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) Admin::user()?->can(Permissions::ManageSettings->value);
    }

    public function mount(): void
    {
        $this->load(request()->query('bolge') === null ? 'home' : (string) request()->query('bolge'));
    }

    public function load(string $region): void
    {
        $manager = resolve(ThemeManager::class);
        $region = array_key_exists($region, $manager->regions()) ? $region : 'home';

        $this->form->fill([
            'region' => $region,
            'blocks' => array_map(fn (array $b): array => [
                'type' => $b['type'],
                'data' => [...$b['settings'], '_visibility' => $b['visibility'] + ['device' => 'all', 'audience' => 'all']],
            ], $manager->regionBlocks($region)),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $manager = resolve(ThemeManager::class);
        $region = (string) ($this->data['region'] ?? 'home');
        $superAdmin = (bool) Admin::user()?->hasRole(Roles::SuperAdmin->value);

        return $schema->statePath('data')->components([
            Select::make('region')->label('Bölge')->options($manager->regions())->required()->live()->selectablePlaceholder(false)
                ->helperText('Etkin tema: '.$manager->active()->name.'. Bölgeler temanın theme.json dosyasında tanımlıdır.')
                ->afterStateUpdated(fn (?string $state) => $this->load((string) $state)),
            Builder::make('blocks')->label('Bloklar')->reorderable()->collapsible()->cloneable()->blockNumbers(false)->maxItems(UpdateThemeRegionsAction::MAX_BLOCKS)
                ->blocks($this->blocksFor($region, $superAdmin))
                ->addActionLabel('Blok ekle'),
        ]);
    }

    public function save(): void
    {
        $state = $this->form->getState();
        $blocks = [];
        foreach ((array) ($state['blocks'] ?? []) as $item) {
            $data = (array) ($item['data'] ?? []);
            $visibility = (array) ($data['_visibility'] ?? []);
            unset($data['_visibility']);
            $blocks[] = ['type' => (string) ($item['type'] ?? ''), 'settings' => $data, 'visibility' => $visibility];
        }

        try {
            resolve(UpdateThemeRegionsAction::class)->handle(resolve(ThemeManager::class)->active()->slug, (string) $state['region'], $blocks, Admin::user());
            Notification::make()->title('Bölge kaydedildi')->body('Mağazayı yenileyerek görebilirsiniz.')->success()->send();
        } catch (InvalidArgumentException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    /** @return list<Block> */
    private function blocksFor(string $region, bool $superAdmin): array
    {
        $blocks = [];
        foreach (resolve(BlockRegistry::class)->forRegion($region, $superAdmin) as $definition) {
            $blocks[] = $this->block($definition);
        }

        return $blocks;
    }

    private function block(BlockDefinition $d): Block
    {
        return Block::make($d->type)->label($d->name)->icon($d->icon)->columns(2)->schema([
            ...SchemaFields::many($d->fields),
            Fieldset::make('Görünürlük')->columnSpanFull()->columns(4)->schema([
                Select::make('_visibility.device')->label('Cihaz')->options(['all' => 'Hepsi', 'mobile' => 'Yalnızca mobil', 'desktop' => 'Yalnızca masaüstü'])->default('all')->selectablePlaceholder(false),
                Select::make('_visibility.audience')->label('Kime')->options(['all' => 'Herkes', 'guest' => 'Misafirler', 'customer' => 'Üyeler'])->default('all')->selectablePlaceholder(false),
                DateTimePicker::make('_visibility.starts_at')->label('Başlangıç')->seconds(false),
                DateTimePicker::make('_visibility.ends_at')->label('Bitiş')->seconds(false),
            ]),
        ]);
    }
}
