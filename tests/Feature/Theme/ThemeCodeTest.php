<?php

declare(strict_types=1);

use App\Support\Hooks\Hooks;
use App\Support\Theme\ThemeCodeScanner;
use App\Support\Theme\ThemeManager;
use App\Support\Theme\ThemeServiceProvider;
use Database\Seeders\CheckoutSeeder;
use Illuminate\Support\Facades\File;

it('keeps every bundled theme presentation-only', function (): void {
    foreach (File::directories(base_path('themes')) as $dir) {
        expect((new ThemeCodeScanner)->scanDirectory($dir))->toBe([], basename($dir).' teması yasak kod içeriyor');
    }
});

it('flags business logic, writes, network, files and shell in theme code', function (string $code, string $rule): void {
    $violations = (new ThemeCodeScanner)->scanCode("<?php\n".$code);

    expect(collect($violations)->pluck('rule')->implode(' | '))->toContain($rule);
})->with([
    ['DB::table("users")->get();', 'yasak statik çağrı DB::'],
    ['\\App\\Domain\\Order\\Actions\\CancelOrderAction::class;', 'yasak sınıf App\\Domain\\Order\\Actions\\CancelOrderAction'],
    ['$p->save();', 'yazma yöntemi save()'],
    ['Product::create([]);', 'yazma yöntemi create()'],
    ['\\App\\Models\\User::first();', 'yasak sınıf App\\Models\\User'],
    ['file_put_contents("x", "y");', 'yasak fonksiyon file_put_contents()'],
    ['echo `ls`;', 'kabuk komutu'],
    ['exec("rm -rf /");', 'yasak fonksiyon exec()'],
    ['Http::get("https://kotu.example");', 'yasak statik çağrı Http::'],
    ['env("APP_KEY");', 'yasak fonksiyon env()'],
    ['echo $_GET["x"];', 'süper global $_GET'],
    ['eval("1");', 'eval'],
    ['require "/etc/passwd";', 'dosya dâhil etme'],
]);

it('allows read-only presentation helpers', function (): void {
    $code = '$m = \\App\\Domain\\Content\\Actions\\MenuBuilder::for("footer"); $c = \\App\\Domain\\Catalog\\Models\\Category::query()->get(); $items = collect(); $items->push(1);';

    expect((new ThemeCodeScanner)->scanCode("<?php\n".$code))->toBe([]);
});

it('loads theme.php registrations only for the active theme chain', function (): void {
    $this->seed(CheckoutSeeder::class);
    $dir = base_path('themes/test-kanca');
    File::ensureDirectoryExists("{$dir}/views/partials");
    File::put("{$dir}/theme.json", json_encode(['name' => 'Test Kanca', 'slug' => 'test-kanca', 'version' => '1.0.0', 'parent' => 'sade']));
    File::put("{$dir}/views/partials/selam.blade.php", '<p id="tema-selam">Selam {{ $arg }}</p>');
    File::put("{$dir}/theme.php", <<<'PHP'
        <?php
        use App\Support\Theme\ThemeContext;
        return function (ThemeContext $theme): void {
            $theme->action('body.open', 'partials.selam');
            $theme->filter('body.classes', fn (array $c): array => [...$c, 'test-kanca-govde']);
        };
        PHP);

    try {
        resolve(ThemeManager::class)->repository()->flush();
        resolve(ThemeManager::class)->activate('test-kanca');
        ThemeServiceProvider::apply();
        $this->get('/')->assertOk()->assertSee('id="tema-selam"', false)->assertSee('test-kanca-govde', false);

        resolve(ThemeManager::class)->activate('sade');
        ThemeServiceProvider::apply();
        expect((string) resolve(Hooks::class)->doAction('body.open'))->toBe('');
    } finally {
        File::deleteDirectory($dir);
        resolve(ThemeManager::class)->activate(null);
        resolve(ThemeManager::class)->repository()->flush();
    }
});
