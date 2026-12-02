<?php

declare(strict_types=1);

use App\Domain\Shared\Validation\TurkishIds;

it('validates TC identity numbers', function (): void {
    expect(TurkishIds::isValidTckn('10000000146'))->toBeTrue()
        ->and(TurkishIds::isValidTckn('10000000147'))->toBeFalse()
        ->and(TurkishIds::isValidTckn('01234567890'))->toBeFalse()
        ->and(TurkishIds::isValidTckn('123'))->toBeFalse();
});

it('validates tax numbers by checksum', function (): void {
    // Kontrol hanesini algoritmayla üret, sonra doğrula.
    $base = '123456789';
    $valid = null;
    foreach (range(0, 9) as $d) {
        if (TurkishIds::isValidVkn($base.$d)) {
            $valid = $base.$d;
        }
    }

    expect($valid)->not->toBeNull()
        ->and(TurkishIds::isValidVkn(substr($valid, 0, 9).(((int) $valid[9] + 1) % 10)))->toBeFalse()
        ->and(TurkishIds::isValidVkn('12345'))->toBeFalse();
});

it('normalizes Turkish phone numbers', function (string $in, ?string $out): void {
    expect(TurkishIds::normalizePhone($in))->toBe($out);
})->with([
    ['0532 123 45 67', '+905321234567'],
    ['+90 (532) 123-45-67', '+905321234567'],
    ['5321234567', '+905321234567'],
    ['0212 555 11 22', '+902125551122'],
    ['12345', null],
]);
