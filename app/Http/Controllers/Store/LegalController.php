<?php

declare(strict_types=1);

namespace App\Http\Controllers\Store;

use App\Domain\Customer\Models\Customer;
use App\Domain\Legal\Actions\ConsentRecorder;
use App\Domain\Legal\Actions\LegalDocumentActions;
use App\Domain\Legal\Enums\LegalDocumentType;
use App\Domain\Legal\Models\DataSubjectRequest;
use App\Domain\Notification\Notifier;
use App\Http\Controllers\Controller;
use App\Http\Requests\Store\DataSubjectRequestForm;
use App\Settings\LegalSettings;
use App\Support\Auth\Permissions;
use App\Support\Consent;
use App\View\Data\Seo;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Yasal metinler, çerez tercihleri ve KVKK başvuru formu. */
class LegalController extends Controller
{
    public function show(string $slug): View
    {
        $type = LegalDocumentType::fromSlug($slug) ?? abort(404);
        $doc = LegalDocumentActions::current($type) ?? abort(404);

        return view('theme::pages.legal', ['doc' => $doc, 'seo' => Seo::make($doc->title)]);
    }

    /** Çerez tercihi: her kategori için ayrı rıza kaydı; "Tümünü reddet" ve "Kabul et" eşit kolaylıkta. */
    public function cookies(Request $request, ConsentRecorder $recorder): RedirectResponse
    {
        $choice = (string) $request->input('choice');
        [$analytics, $marketing] = match ($choice) {
            'all' => [true, true],
            'none' => [false, false],
            default => [$request->boolean('analytics'), $request->boolean('marketing')],
        };

        $previous = Consent::current();
        $cookie = Consent::make($analytics, $marketing, $previous['id']);
        $id = (string) json_decode((string) $cookie->getValue(), true)['id'];

        foreach (['cookies_analytics' => $analytics, 'cookies_marketing' => $marketing] as $purpose => $granted) {
            $was = $purpose === 'cookies_analytics' ? $previous['analytics'] : $previous['marketing'];
            if (! $previous['decided'] || $was !== $granted) {
                $customer = auth('customer')->user();
                $recorder->record($purpose, $granted ? 'granted' : 'withdrawn', 'cookie_banner', $customer instanceof Customer ? $customer->id : null, 'cookie:'.$id, $request->ip());
            }
        }

        $response = back()->withCookie($cookie)->with('cookie_saved', true);
        // Reddedilen kategorilerde analitik çerezleri silinmeye çalışılır (birinci taraf).
        if (! $analytics) {
            foreach (array_keys($request->cookies->all()) as $name) {
                if (str_starts_with((string) $name, '_ga') || $name === '_gid') {
                    $response->withoutCookie((string) $name);
                }
            }
        }
        if (! $marketing && $request->cookies->has('_fbp')) {
            $response->withoutCookie('_fbp');
        }

        return $response;
    }

    public function dsrForm(): View
    {
        $seo = Seo::make(__('KVKK başvuru formu'));
        $seo->noindex = true;

        return view('theme::pages.dsr', ['types' => DataSubjectRequest::TYPES, 'legal' => resolve(LegalSettings::class), 'seo' => $seo]);
    }

    public function dsrSubmit(DataSubjectRequestForm $request): RedirectResponse
    {
        if ($request->filled('website')) {
            return back()->with('dsr_ok', __('Başvurunuz alındı.'));
        }

        $dsr = new DataSubjectRequest;
        $dsr->forceFill([
            'reference' => 'KVKK-'.now()->format('Y').'-'.Str::upper(Str::random(6)),
            // id() oturumdaki değere düşer (kullanıcı silinmiş olsa bile); yalnızca gerçekten var olan müşteri bağlanır.
            'customer_id' => auth('customer')->user()?->getAuthIdentifier(),
            'applicant_name' => strip_tags((string) $request->validated('name')),
            'applicant_email' => mb_strtolower((string) $request->validated('email')),
            'applicant_phone' => $request->validated('phone'),
            'request_type' => $request->validated('request_type'),
            'details' => mb_substr(strip_tags((string) $request->validated('details')), 0, 5000),
            'status' => 'received',
            'due_at' => now()->addDays(resolve(LegalSettings::class)->dsr_response_days),
            'ip_hash' => hash('sha256', $request->ip().config('app.key')),
        ])->save();

        $url = url(trim((string) config('store.admin_path'), '/').'/kvkk-basvurulari');
        resolve(Notifier::class)->panel(Permissions::ManageCustomers->value, "KVKK başvurusu: {$dsr->reference}", 'Son yanıt tarihi: '.$dsr->due_at->format('d.m.Y'), $url, 'warning');
        resolve(Notifier::class)->adminMail('admin.dsr', "KVKK başvurusu: {$dsr->reference}", 'Yasal süre içinde yanıtlanmalı. Son tarih: '.$dsr->due_at->format('d.m.Y'), $url);

        return back()->with('dsr_ok', __('Başvurunuz alındı. Başvuru numaranız: :ref. Kimliğinizi doğrulamak için sizinle iletişime geçebiliriz.', ['ref' => $dsr->reference]));
    }
}
