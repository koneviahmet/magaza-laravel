<?php

declare(strict_types=1);

use App\Domain\Shared\Enums\Currency;
use App\Settings\CommerceSettings;
use App\Settings\GeneralSettings;
use App\Support\Store\Store;

it('reads store values from database settings', function (): void {
    $general = resolve(GeneralSettings::class);
    $general->store_name = 'Deneme Mağaza';
    $general->save();

    expect(resolve(Store::class)->name())->toBe('Deneme Mağaza');
});

it('uses settings currency and formats money', function (): void {
    $commerce = resolve(CommerceSettings::class);
    $commerce->currency = 'USD';
    $commerce->save();

    expect(store()->currency())->toBe(Currency::USD)
        ->and(money(1000)->currency)->toBe(Currency::USD);
});

it('logs settings changes to the activity log', function (): void {
    $general = resolve(GeneralSettings::class);
    $general->tagline = 'El yapımı tesbihler';
    $general->save();

    $this->assertDatabaseHas('activity_log', ['log_name' => 'settings', 'description' => 'Ayarlar güncellendi']);
});

it('exposes config based values', function (): void {
    expect(store()->code())->toBe(config('store.code'))
        ->and(store()->locales())->toContain('tr')
        ->and(store()->adminPath())->toBe('yonetim');
});
