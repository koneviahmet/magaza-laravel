<?php

declare(strict_types=1);

namespace App\Filament\Clusters\Settings\Pages;

use App\Domain\Content\Actions\UpdateThemeSettingsAction;
use App\Filament\Clusters\Settings\SettingsCluster;
use App\Filament\Support\Admin;
use App\Settings\ThemeSettings;
use App\Support\Auth\Permissions;
use App\Support\Auth\Roles;
use App\Support\Theme\Theme;
use App\Support\Theme\ThemeManager;
use App\Support\Theme\ThemePackages;
use App\Support\Theme\ThemePreview;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Görünüm → Temalar (Faz 21.9): tema galerisi. Etkinleştir, canlı önizle, alt tema oluştur, paket indir,
 * ayarları dışa/içe aktar, kurulu temayı sil. Zip yükleme yalnızca THEMES_ALLOW_UPLOAD=true ve Süper Admin (K-086).
 */
class ManageThemes extends Page
{
    protected static ?string $cluster = SettingsCluster::class;

    protected string $view = 'filament.pages.manage-themes';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSwatch;

    protected static ?string $navigationLabel = 'Temalar';

    protected static ?string $title = 'Temalar';

    protected static ?string $slug = 'temalar';

    protected static ?int $navigationSort = 1;

    public static function canAccess(): bool
    {
        return (bool) Admin::user()?->can(Permissions::ManageSettings->value);
    }

    public static function uploadAllowed(): bool
    {
        return (bool) config('store.themes_allow_upload') && (bool) Admin::user()?->hasRole(Roles::SuperAdmin->value);
    }

    /** @return list<Theme> */
    public function getThemes(): array
    {
        return array_values(resolve(ThemeManager::class)->repository()->all());
    }

    public function activeSlug(): string
    {
        return (string) (resolve(ThemeSettings::class)->active ?? resolve(ThemeManager::class)->active()->slug);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('upload')->label('Tema yükle (.zip)')->icon(Heroicon::OutlinedArrowUpTray)
                ->visible(fn (): bool => self::uploadAllowed())
                ->modalDescription('Tema paketi Blade (PHP) içerir; yalnızca güvendiğiniz kaynaktan yükleyin. Paket doğrulanır ve yasak kod taranır.')
                ->schema([
                    FileUpload::make('zip')->label('Paket')->disk('local')->directory('theme-upload-tmp')->acceptedFileTypes(['application/zip', 'application/x-zip-compressed'])->maxSize(20480)->required(),
                    Toggle::make('overwrite')->label('Aynı kodlu kurulu temanın üzerine yaz'),
                ])
                ->action(function (array $data): void {
                    abort_unless(self::uploadAllowed(), 403);
                    $path = Storage::disk('local')->path((string) $data['zip']);
                    try {
                        $theme = resolve(ThemePackages::class)->install($path, (bool) ($data['overwrite'] ?? false));
                        activity('theme')->causedBy(Admin::user())->withProperties(['theme' => $theme->slug, 'version' => $theme->version])->log('Tema yüklendi');
                        Notification::make()->title("{$theme->name} kuruldu")->success()->send();
                    } catch (InvalidArgumentException $e) {
                        Notification::make()->title('Tema kurulamadı')->body($e->getMessage())->danger()->persistent()->send();
                    } finally {
                        Storage::disk('local')->delete((string) $data['zip']);
                    }
                }),
        ];
    }

    public function activateAction(): Action
    {
        return Action::make('activate')->label('Etkinleştir')->requiresConfirmation()
            ->action(function (array $arguments): void {
                $slug = (string) $arguments['theme'];
                resolve(UpdateThemeSettingsAction::class)->handle($slug, resolve(ThemeManager::class)->storedValues($slug), null, Admin::user(), activate: true);
                Notification::make()->title('Tema etkinleştirildi')->success()->send();
            });
    }

    public function previewAction(): Action
    {
        return Action::make('preview')->label('Önizle')->color('gray')
            ->action(function (array $arguments): void {
                $slug = (string) $arguments['theme'];
                $url = ThemePreview::start(Admin::user() ?? abort(403), $slug, resolve(ThemeManager::class)->storedValues($slug));
                $this->js('window.open('.json_encode($url).', "_blank", "noopener")');
            });
    }

    public function childAction(): Action
    {
        return Action::make('child')->label('Alt tema oluştur')->color('gray')
            ->schema([
                TextInput::make('name')->label('Ad')->required()->maxLength(60),
                TextInput::make('slug')->label('Kod')->required()->regex('/^[a-z][a-z0-9-]{1,31}$/')->helperText('Küçük harf, rakam, tire'),
            ])
            ->action(function (array $data, array $arguments): void {
                try {
                    $theme = resolve(ThemePackages::class)->createChild((string) $arguments['theme'], (string) $data['name'], (string) $data['slug']);
                    activity('theme')->causedBy(Admin::user())->withProperties(['theme' => $theme->slug, 'parent' => $theme->parent])->log('Alt tema oluşturuldu');
                    Notification::make()->title("{$theme->name} oluşturuldu")->body('Dosyalar: storage/app/themes/'.$theme->slug)->success()->send();
                } catch (InvalidArgumentException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }

    public function packageAction(): Action
    {
        return Action::make('package')->label('Paket indir')->color('gray')
            ->action(fn (array $arguments): BinaryFileResponse => response()->download(resolve(ThemePackages::class)->package((string) $arguments['theme']))->deleteFileAfterSend());
    }

    public function exportAction(): Action
    {
        return Action::make('export')->label('Ayarları dışa aktar')->color('gray')
            ->action(fn (array $arguments): StreamedResponse => response()->streamDownload(function () use ($arguments): void {
                echo json_encode(resolve(ThemePackages::class)->exportSettings((string) $arguments['theme']), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }, 'tema-ayarlari-'.$arguments['theme'].'.json', ['Content-Type' => 'application/json']));
    }

    public function importAction(): Action
    {
        return Action::make('import')->label('Ayarları içe aktar')->color('gray')
            ->schema([FileUpload::make('json')->label('Ayar dosyası (.json)')->disk('local')->directory('theme-upload-tmp')->acceptedFileTypes(['application/json', 'text/plain'])->maxSize(1024)->required()])
            ->action(function (array $data, array $arguments): void {
                $raw = (string) Storage::disk('local')->get((string) $data['json']);
                Storage::disk('local')->delete((string) $data['json']);
                $json = json_decode($raw, true);
                if (! is_array($json)) {
                    Notification::make()->title('Geçersiz JSON')->danger()->send();

                    return;
                }
                resolve(ThemePackages::class)->importSettings((string) $arguments['theme'], $json, Admin::user());
                Notification::make()->title('Ayarlar içe aktarıldı (beyaz listeden geçirildi)')->success()->send();
            });
    }

    public function deleteAction(): Action
    {
        return Action::make('delete')->label('Sil')->color('danger')->requiresConfirmation()
            ->modalDescription('Kurulu tema dosyaları silinir. Bu işlem geri alınamaz.')
            ->action(function (array $arguments): void {
                try {
                    resolve(ThemePackages::class)->delete((string) $arguments['theme']);
                    activity('theme')->causedBy(Admin::user())->withProperties(['theme' => $arguments['theme']])->log('Tema silindi');
                    Notification::make()->title('Tema silindi')->success()->send();
                } catch (InvalidArgumentException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }
}
