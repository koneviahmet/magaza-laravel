<?php

declare(strict_types=1);

use App\Domain\Cart\CartResolver;
use App\Domain\Catalog\Actions\SaveProductAction;
use App\Domain\Catalog\Models\Product;
use App\Domain\Shared\ValueObjects\Money;
use App\Domain\Shipping\Models\ShippingMethod;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', fn () => $this->toBe(1));

/** Bir işlemin çalıştırdığı SQL sorgu sayısı (performans bütçesi testleri). */
function countQueries(callable $callback): int
{
    $count = 0;
    DB::listen(function () use (&$count): void {
        $count++;
    });
    $callback();

    return $count;
}

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/** Katalog testleri için: varsayılan varyantlı ürün (Action ile). */
function makeProduct(array $overrides = [], array $variant = []): Product
{
    return resolve(SaveProductAction::class)->handle([
        'name' => 'Deneme Tesbih '.fake()->unique()->numberBetween(1, 99999),
        'vat_rate' => 20,
        ...$overrides,
        'default_variant' => ['price' => Money::parse('1.000,00'), 'stock' => 5, ...$variant],
    ]);
}

/** Ödeme formu için geçerli veri (İstanbul, bireysel). */
function checkoutPayload(array $overrides = []): array
{
    return array_replace_recursive([
        'email' => 'ali@example.com',
        'phone' => '0532 123 45 67',
        'shipping' => [
            'first_name' => 'Ali', 'last_name' => 'Yılmaz', 'province_id' => 34, 'district' => 'Kadıköy',
            'address_line' => 'Moda Cad. No: 12 Daire: 3', 'postal_code' => '34710', 'billing_type' => 'individual',
        ],
        'shipping_method_id' => ShippingMethod::query()->orderBy('sort_order')->value('id'),
        'payment_method' => 'bank_transfer',
        'accept_preliminary' => '1',
        'accept_distance_sales' => '1',
    ], $overrides);
}

/** Test istemcisi çerezleri taşımaz: yanıttaki (şifreli) sepet çerezini sonraki isteklere ekler. */
function keepCartCookie($test, TestResponse $response): void
{
    $cookie = collect($response->headers->getCookies())->first(fn ($c): bool => $c->getName() === CartResolver::COOKIE);

    if ($cookie !== null && $cookie->getValue() !== null) {
        $plain = CookieValuePrefix::remove(decrypt($cookie->getValue(), false));
        $test->withCookie(CartResolver::COOKIE, $plain);
    }
}
