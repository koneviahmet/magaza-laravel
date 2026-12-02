<?php

declare(strict_types=1);

namespace App\Filament\Clusters\Settings\Pages;

use App\Domain\Plugin\Actions\ActivatePluginAction;
use App\Domain\Plugin\Actions\DeactivatePluginAction;
use App\Domain\Plugin\Actions\UninstallPluginAction;
use App\Domain\Plugin\Actions\UpdatePluginSettingsAction;
use App\Filament\Clusters\Settings\SettingsCluster;
use App\Filament\Support\Admin;
use App\Filament\Support\SchemaFields;
use App\Settings\PluginSettings;
use App\Support\Auth\Permissions;
use App\Support\Auth\Roles;
use App\Support\Plugins\PluginManager;
use App\Support\Plugins\PluginManifest;
use App\Support\Plugins\PluginPackages;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * Ayarlar → Eklentiler (Faz 22.4): liste, etkinleştir / devre dışı bırak, ayarlar, kaldır, zip yükleme.
 * Eklenti kodu tam yetkili PHP olduğundan (K-092) yaşam döngüsü işlemleri yalnızca Süper Admin; ayarlar "ayarları yönet" yetkisiyle.
 */
class ManagePlugins extends Page
{
    protected static ?string $cluster = SettingsCluster::class;

    protected string $view = 'filament.pages.manage-plugins';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPuzzlePiece;

    protected static ?string $navigationLabel = 'Eklentiler';

    protected static ?string $title = 'Eklentiler';

    protected static ?string $slug = 'eklentiler';

    protected static ?int $navigationSort = 4;

    public static function canAccess(): bool
    {
        return (bool) Admin::user()?->can(Permissions::ManageSettings->value);
    }

    public static function superAdmin(): bool
    {
        return (bool) Admin::user()?->hasRole(Roles::SuperAdmin->value);
    }

    public static function uploadAllowed(): bool
    {
        return (bool) config('store.plugins_allow_upload') && self::superAdmin();
    }

    /** @return list<array{manifest: PluginManifest, status: string, problem: string|null, failure: array{message: string, at: string}|null}> */
    public function getPlugins(): array
    {
        $manager = resolve(PluginManager::class);
        $manager->repository()->flush();
        resolve(PluginSettings::class)->refresh();

        return array_values(array_map(fn (PluginManifest $m): array => [
            'manifest' => $m,
            'status' => $manager->status($m),
            'problem' => $manager->problem($m, [...$manager->activeSlugs(), $m->slug]),
            'failure' => $manager->failure($m->slug),
        ], $manager->repository()->all()));
    }

    /** @return array<string, string> */
    public function getInvalid(): array
    {
        return resolve(PluginManager::class)->repository()->invalid();
    }

    public function safeMode(): bool
    {
        return resolve(PluginManager::class)->safeMode();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('upload')->label('Eklenti yükle (.zip)')->icon(Heroicon::OutlinedArrowUpTray)
                ->visible(fn (): bool => self::uploadAllowed())
                ->modalDescription('Eklenti, sunucuda tam yetkiyle çalışan PHP kodudur. Yalnızca güvendiğiniz kaynaktan yükleyin.')
                ->schema([
                    FileUpload::make('zip')->label('Paket')->disk('local')->directory('plugin-upload-tmp')->acceptedFileTypes(['application/zip', 'application/x-zip-compressed'])->maxSize(20480)->required(),
                    Toggle::make('overwrite')->label('Aynı kodlu kurulu eklentinin üzerine yaz (güncelle)'),
                ])
                ->action(function (array $data): void {
                    abort_unless(self::uploadAllowed(), 403);
                    try {
                        $plugin = resolve(PluginPackages::class)->install(Storage::disk('local')->path((string) $data['zip']), (bool) ($data['overwrite'] ?? false));
                        activity('plugin')->causedBy(Admin::user())->withProperties(['plugin' => $plugin->slug, 'version' => $plugin->version])->log('Eklenti yüklendi');
                        Notification::make()->title("{$plugin->name} kuruldu")->body('Etkinleştirmek için listeden seçin.')->success()->send();
                    } catch (InvalidArgumentException $e) {
                        Notification::make()->title('Eklenti kurulamadı')->body($e->getMessage())->danger()->persistent()->send();
                    } finally {
                        Storage::disk('local')->delete((string) $data['zip']);
                    }
                }),
        ];
    }

    public function activateAction(): Action
    {
        return Action::make('activate')->label('Etkinleştir')->requiresConfirmation()
            ->visible(fn (): bool => self::superAdmin())
            ->modalDescription('Eklentinin veritabanı tabloları oluşturulur ve kodu her istekte çalışır.')
            ->action(function (array $arguments): void {
                abort_unless(self::superAdmin(), 403);
                try {
                    $plugin = resolve(ActivatePluginAction::class)->handle((string) $arguments['plugin'], Admin::user());
                    Notification::make()->title("{$plugin->name} etkinleştirildi")->success()->send();
                } catch (InvalidArgumentException $e) {
                    Notification::make()->title('Etkinleştirilemedi')->body($e->getMessage())->danger()->persistent()->send();
                }
            });
    }

    public function deactivateAction(): Action
    {
        return Action::make('deactivate')->label('Devre dışı bırak')->color('gray')->requiresConfirmation()
            ->visible(fn (): bool => self::superAdmin())
            ->modalDescription('Eklenti çalışmayı durdurur; verileri ve ayarları korunur.')
            ->action(function (array $arguments): void {
                abort_unless(self::superAdmin(), 403);
                try {
                    resolve(DeactivatePluginAction::class)->handle((string) $arguments['plugin'], Admin::user());
                    Notification::make()->title('Eklenti devre dışı')->success()->send();
                } catch (InvalidArgumentException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }

    public function settingsAction(): Action
    {
        return Action::make('settings')->label('Ayarlar')->color('gray')->icon(Heroicon::OutlinedCog6Tooth)
            ->modalHeading(fn (array $arguments): string => (resolve(PluginManager::class)->repository()->find((string) $arguments['plugin'])->name ?? 'Eklenti').' — ayarlar')
            ->modalSubmitActionLabel('Kaydet')
            ->fillForm(function (array $arguments): array {
                $slug = (string) $arguments['plugin'];
                $fields = resolve(PluginManager::class)->repository()->find($slug)->settings ?? [];
                $manager = resolve(PluginManager::class);
                $values = [];
                foreach ($fields as $key => $field) {
                    $values[$key] = ($field['type'] ?? 'text') === 'secret' ? null : $manager->setting($slug, $key);
                }

                return $values;
            })
            ->schema(fn (array $arguments): array => SchemaFields::many(resolve(PluginManager::class)->repository()->find((string) $arguments['plugin'])->settings ?? []))
            ->action(function (array $data, array $arguments): void {
                abort_unless(self::canAccess(), 403);
                resolve(UpdatePluginSettingsAction::class)->handle((string) $arguments['plugin'], $data, Admin::user());
                Notification::make()->title('Ayarlar kaydedildi')->success()->send();
            });
    }

    public function uninstallAction(): Action
    {
        return Action::make('uninstall')->label('Kaldır')->color('danger')->requiresConfirmation()
            ->visible(fn (): bool => self::superAdmin())
            ->modalHeading('Eklentiyi kaldır')
            ->modalDescription('Eklentinin tabloları, kayıtları, izinleri ve ayarları SİLİNİR. Bu işlem geri alınamaz.')
            ->schema(fn (array $arguments): array => resolve(PluginManager::class)->repository()->find((string) $arguments['plugin'])?->installed
                ? [Toggle::make('delete_files')->label('Eklenti dosyalarını da sil (storage/app/plugins)')]
                : [])
            ->action(function (array $data, array $arguments): void {
                abort_unless(self::superAdmin(), 403);
                try {
                    resolve(UninstallPluginAction::class)->handle((string) $arguments['plugin'], Admin::user(), (bool) ($data['delete_files'] ?? false));
                    Notification::make()->title('Eklenti kaldırıldı')->success()->send();
                } catch (InvalidArgumentException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }
}
