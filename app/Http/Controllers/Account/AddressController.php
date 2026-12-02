<?php

declare(strict_types=1);

namespace App\Http\Controllers\Account;

use App\Domain\Checkout\Data\AddressData;
use App\Domain\Customer\Actions\SaveAddressAction;
use App\Domain\Customer\Models\Customer;
use App\Domain\Shared\Models\Province;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\AddressRequest;
use App\View\Data\Seo;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Adres defteri. Adresler yalnızca oturumdaki müşterinin ilişkisi üzerinden bulunur (başkasının adresi → 404). */
class AddressController extends Controller
{
    public function index(Request $request): View
    {
        return view('theme::account.addresses', [
            'addresses' => $this->customer($request)->addresses()->with('province')->orderByDesc('is_default')->latest('id')->get(),
            'seo' => $this->seo(__('Adreslerim')),
        ]);
    }

    public function create(): View
    {
        return view('theme::account.address-form', ['address' => null, 'provinces' => Province::options(), 'seo' => $this->seo(__('Yeni adres'))]);
    }

    public function store(AddressRequest $request, SaveAddressAction $save): RedirectResponse
    {
        return $this->save($request, $save, null);
    }

    public function edit(Request $request, int $address): View
    {
        return view('theme::account.address-form', [
            'address' => $this->customer($request)->addresses()->findOrFail($address),
            'provinces' => Province::options(),
            'seo' => $this->seo(__('Adresi düzenle')),
        ]);
    }

    public function update(AddressRequest $request, SaveAddressAction $save, int $address): RedirectResponse
    {
        return $this->save($request, $save, $address);
    }

    public function destroy(Request $request, SaveAddressAction $save, int $address): RedirectResponse
    {
        $save->delete($this->customer($request), $address);

        return to_route('store.account.addresses')->with('account_status', __('Adres silindi.'));
    }

    public function makeDefault(Request $request, SaveAddressAction $save, int $address): RedirectResponse
    {
        $customer = $this->customer($request);
        $save->makeDefault($customer, $customer->addresses()->findOrFail($address));

        return to_route('store.account.addresses')->with('account_status', __('Varsayılan adres güncellendi.'));
    }

    private function save(AddressRequest $request, SaveAddressAction $save, ?int $id): RedirectResponse
    {
        try {
            $save->handle($this->customer($request), AddressData::fromArray($request->validated()), $request->validated('label'), $request->boolean('is_default'), $id);
        } catch (\DomainException $e) {
            return back()->withInput()->with('account_error', $e->getMessage());
        }

        return to_route('store.account.addresses')->with('account_status', __('Adres kaydedildi.'));
    }

    private function customer(Request $request): Customer
    {
        $customer = $request->user('customer');
        abort_unless($customer instanceof Customer, 403);

        return $customer;
    }

    private function seo(string $title): Seo
    {
        $seo = Seo::make($title);
        $seo->noindex = true;

        return $seo;
    }
}
