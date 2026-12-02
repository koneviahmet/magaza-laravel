<?php

declare(strict_types=1);

use App\Domain\Content\Actions\UpdateThemeSettingsAction;
use App\Settings\ThemeSettings;
use App\Support\Theme\InvalidThemeManifest;
use App\Support\Theme\Theme;
use App\Support\Theme\ThemeManager;
use App\Support\Theme\ThemeRepository;
use App\Support\Theme\TokenCompiler;
use Illuminate\Support\Facades\File;

function themes(): ThemeManager
{
    return resolve(ThemeManager::class);
}

it('discovers the bundled themes', function (): void {
    expect(array_keys(themes()->repository()->all()))->toBe(['kehribar', 'sade', 'zarif']);
});

it('resolves the active theme with fallbacks', function (): void {
    expect(themes()->active()->slug)->toBe('sade');

    $settings = resolve(ThemeSettings::class);
    $settings->active = 'olmayan-tema';
    $settings->save();
    themes()->activate(null);

    expect(themes()->active()->slug)->toBe('sade');
});

it('builds the parent chain and view paths', function (): void {
    themes()->activate('zarif');

    expect(array_map(fn (Theme $t): string => $t->slug, themes()->chain()))->toBe(['zarif', 'sade'])
        ->and(themes()->viewPaths()[0])->toEndWith('themes/zarif/views');
});

it('merges settings with child overrides', function (): void {
    themes()->activate('zarif');

    expect(themes()->setting('layout.product_grid'))->toBe(3)
        ->and(themes()->setting('layout.sticky_header'))->toBeTrue() // Sade'den miras
        ->and(themes()->fonts())->toContain('Cormorant Garamond', 'Inter Variable');
});

it('never prints unsafe values into CSS', function (): void {
    resolve(UpdateThemeSettingsAction::class)->handle('sade', [
        'colors.primary' => 'red;}body{display:none',
        'typography.body_font' => 'Comic Sans</style><script>',
        'layout.radius' => 'lg',
        'typography.base_size' => 99,
    ]);

    $css = themes()->tokensCss();

    expect($css)->toContain('--color-primary:#292524')
        ->toContain('--radius-base:0.75rem')
        ->toContain('--text-base-size:16px')
        ->not->toContain('display:none')->not->toContain('script');
});

it('picks a readable text color on the primary color', function (): void {
    expect(TokenCompiler::readableOn('#fbf8f3'))->toBe('#111111')
        ->and(TokenCompiler::readableOn('#292524'))->toBe('#ffffff')
        ->and(TokenCompiler::contrastRatio('#000000', '#ffffff'))->toBe(21.0);
});

it('activates a theme, bumps the revision and filters the home layout', function (): void {
    $before = resolve(ThemeSettings::class)->revision;

    resolve(UpdateThemeSettingsAction::class)->handle('zarif', ['colors.primary' => '#123456'], [
        ['type' => 'hero', 'settings' => ['title' => '<b>Merhaba</b>', 'button_url' => 'javascript:alert(1)']],
        ['type' => 'bilinmeyen', 'settings' => []],
    ], activate: true);

    $settings = resolve(ThemeSettings::class)->refresh();
    expect($settings->active)->toBe('zarif')
        ->and($settings->revision)->toBe($before + 1)
        ->and($settings->layouts['zarif'])->toBe([['type' => 'hero', 'settings' => ['title' => 'Merhaba']]])
        ->and(themes()->active()->slug)->toBe('zarif')
        ->and(themes()->tokensCss())->toContain('--color-primary:#123456');
});

it('rejects invalid manifests', function (string $json, string $message): void {
    $root = storage_path('framework/testing/themes-'.uniqid());
    File::ensureDirectoryExists("{$root}/bozuk");
    File::put("{$root}/bozuk/theme.json", $json);

    try {
        expect(fn (): array => (new ThemeRepository($root))->all())->toThrow(InvalidThemeManifest::class, $message);
    } finally {
        File::deleteDirectory($root);
    }
})->with([
    ['{"name":"B","slug":"baska","version":"1.0.0"}', 'slug klasör'],
    ['{"name":"B","slug":"bozuk","version":"1"}', 'semver'],
    ['{"name":"B","slug":"bozuk","version":"1.0.0","parent":"yok"}', 'parent'],
    ['{"name":"B","slug":"bozuk","version":"1.0.0","settings":{"c":{"fields":{"x":{"type":"text","token":"--x"}}}}}', 'metin alanı'],
    ['{"name":"B","slug":"bozuk","version":"1.0.0","settings":{"c":{"fields":{"x":{"type":"select","options":["a"],"default":"b"}}}}}', 'varsayılan'],
]);
