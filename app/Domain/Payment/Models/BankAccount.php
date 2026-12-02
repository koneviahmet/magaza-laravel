<?php

declare(strict_types=1);

namespace App\Domain\Payment\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $bank_name
 * @property string $account_holder
 * @property string $iban
 * @property string|null $branch
 */
#[Fillable(['bank_name', 'account_holder', 'iban', 'branch', 'currency', 'is_active', 'sort_order'])]
class BankAccount extends Model
{
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** TR33 0006 1005 1978 6457 8413 26 */
    public function formattedIban(): string
    {
        return trim(chunk_split($this->iban, 4, ' '));
    }

    /** ISO 13616 mod-97 doğrulaması (TR: 26 karakter). */
    public static function isValidIban(string $iban): bool
    {
        $iban = strtoupper(preg_replace('/\s+/', '', $iban) ?? '');

        if (! preg_match('/^TR\d{24}$/', $iban)) {
            return false;
        }

        $rearranged = substr($iban, 4).substr($iban, 0, 4);
        $numeric = '';
        foreach (str_split($rearranged) as $ch) {
            $numeric .= ctype_alpha($ch) ? (string) (ord($ch) - 55) : $ch;
        }

        return bcmod($numeric, '97') === '1';
    }
}
