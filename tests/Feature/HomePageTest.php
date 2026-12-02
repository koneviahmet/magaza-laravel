<?php

declare(strict_types=1);

test('status page shows the infrastructure status', function (): void {
    $this->get('/durum')
        ->assertOk()
        ->assertSee(store()->name())
        ->assertSee('Servisler')
        ->assertSee('₺1.299,90', false);
});

test('store config reads from environment', function (): void {
    expect(config('store.currency'))->toBe('TRY')
        ->and(config('app.timezone'))->toBe('Europe/Istanbul')
        ->and(app()->getLocale())->toBe('tr');
});
