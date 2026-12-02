<?php

declare(strict_types=1);

use App\Domain\Catalog\Support\SlugGenerator;

it('converts Turkish characters', function (string $in, string $out): void {
    expect(SlugGenerator::slugify($in))->toBe($out);
})->with([
    ['Sıkma Kehribar Tesbih', 'sikma-kehribar-tesbih'],
    ['Oltu Taşı 99\'luk Gümüş İmameli', 'oltu-tasi-99luk-gumus-imameli'],
    ['ÇĞİÖŞÜ çğıöşü', 'cgiosu-cgiosu'],
]);
