<?php

declare(strict_types=1);

namespace App\Filament\Resources\Legal\Pages;

use App\Domain\Content\Models\NewsletterSubscriber;
use App\Domain\Customer\Models\Customer;
use App\Filament\Resources\Legal\ConsentRecordResource;
use App\Filament\Support\Admin;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListConsentRecords extends ListRecords
{
    protected static string $resource = ConsentRecordResource::class;

    /**
     * İYS'ye elle yükleme için güncel e-posta izinleri (üye izni + onaylı bülten).
     * Doğrudan İYS API entegrasyonu doküman ve hesap bilgisi teyit edilince eklenecek (ACIK-KARARLAR).
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('iysExport')->label('İzinli e-postaları dışa aktar (İYS)')->icon(Heroicon::OutlinedArrowDownTray)
                ->action(function (): StreamedResponse {
                    activity('legal')->causedBy(Admin::user())->log('İYS için izin listesi dışa aktarıldı');

                    return response()->streamDownload(function (): void {
                        $out = fopen('php://output', 'w');
                        if ($out === false) {
                            return;
                        }
                        fputcsv($out, ['email', 'izin_tarihi', 'kaynak']);
                        $seen = [];
                        Customer::query()->whereNotNull('marketing_opt_in_at')->where('status', 'active')->orderBy('id')
                            ->each(function (Customer $c) use ($out, &$seen): void {
                                $seen[$c->email] = true;
                                fputcsv($out, [$c->email, $c->marketing_opt_in_at?->toIso8601String(), 'uyelik']);
                            });
                        NewsletterSubscriber::query()->where('status', 'confirmed')->orderBy('id')
                            ->each(function (NewsletterSubscriber $s) use ($out, &$seen): void {
                                if (! isset($seen[$s->email])) {
                                    fputcsv($out, [$s->email, $s->getAttribute('confirmed_at')?->toIso8601String(), 'bulten']);
                                }
                            });
                        fclose($out);
                    }, 'iys-eposta-izinleri-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
                }),
        ];
    }
}
