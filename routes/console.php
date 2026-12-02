<?php

use App\Domain\Catalog\Actions\RefreshScheduledPricesAction;
use App\Domain\Customer\Actions\AccountDeletionActions;
use App\Domain\Legal\Actions\RetentionActions;
use App\Domain\Notification\Actions\AbandonedCartActions;
use App\Domain\Notification\Models\NotificationLog;
use App\Domain\Order\Actions\ReleaseExpiredReservationsAction;
use App\Support\Install\Doctor;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function (): void {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Ödeme bekleyen siparişlerin süresi dolan stok rezervasyonlarını geri bırak (Faz 6).
Schedule::call(fn () => resolve(ReleaseExpiredReservationsAction::class)->handle())
    ->name('release-expired-reservations')->everyMinute()->withoutOverlapping()->onOneServer();

// Zamanlanmış indirimlerin başlangıç/bitişi: fiyat geçmişi + liste fiyatı (Faz 19).
Schedule::call(fn () => resolve(RefreshScheduledPricesAction::class)->handle())
    ->name('catalog:refresh-scheduled')->everyFiveMinutes()->withoutOverlapping()->onOneServer();

// KVKK: bekleme süresi dolan hesap silme taleplerini anonimleştir (Faz 9).
Schedule::call(fn () => resolve(AccountDeletionActions::class)->processDue())
    ->name('anonymize-deleted-customers')->dailyAt('03:00')->withoutOverlapping()->onOneServer();

// Terk edilmiş sepet hatırlatması (ayardan açılır; yalnızca ticari ileti izni olanlara) — Faz 12.
Schedule::call(fn () => resolve(AbandonedCartActions::class)->sendDue())
    ->name('abandoned-cart-reminders')->everyFifteenMinutes()->withoutOverlapping()->onOneServer();

// Gönderim kayıtlarını 1 yıl sonra temizle (KVKK saklama — süre hukukçu teyidine bağlı).
Schedule::call(fn () => NotificationLog::query()->where('created_at', '<', now()->subYear())->delete())
    ->name('purge-notification-logs')->daily();

// KVKK periyodik imha (haftalık; yönetmelik en fazla 6 ay aralık öngörür — teyit) — Faz 13.
Schedule::call(fn () => resolve(RetentionActions::class)->run())
    ->name('data-retention')->weeklyOn(1, '04:00')->withoutOverlapping()->onOneServer();

// Şifreli yedekleme (veritabanı + medya) — Faz 14. Şifre: BACKUP_ARCHIVE_PASSWORD, hedefler: BACKUP_DISKS.
Schedule::command('backup:clean')->dailyAt('01:00')->onOneServer();
Schedule::command('backup:run')->dailyAt('01:30')->onOneServer()->withoutOverlapping();
Schedule::command('backup:monitor')->dailyAt('03:30')->onOneServer();
// Aylık geri yükleme tatbikatı (arşiv + döküm doğrulama; tam yükleme elle: --import) — Faz 18.
Schedule::command('store:restore-drill')->monthlyOn(1, '05:00')->onOneServer()->withoutOverlapping();

// Zamanlayıcının çalıştığını store:doctor'a bildirir (Faz 17).
Schedule::call(fn () => Cache::forever(Doctor::HEARTBEAT, now()->toIso8601String()))
    ->name('scheduler-heartbeat')->everyMinute();
