<?php

declare(strict_types=1);

namespace App\Domain\Order\Actions;

use Illuminate\Support\Facades\DB;

/**
 * Yıllık sıralı sipariş numarası: TSB-2026-000123. Sayaç satırı kilitlenir (transaction içinde çağrılmalı).
 */
final class GenerateOrderNumberAction
{
    public function handle(): string
    {
        $prefix = strtoupper(preg_replace('/[^A-Z0-9]/i', '', store()->orderPrefix()) ?: 'ORD');
        $year = (int) now('Europe/Istanbul')->year;

        DB::table('order_number_sequences')->insertOrIgnore(['prefix' => $prefix, 'year' => $year, 'last_value' => 0]);

        $current = (int) DB::table('order_number_sequences')->where('prefix', $prefix)->where('year', $year)->lockForUpdate()->value('last_value');
        $next = $current + 1;

        DB::table('order_number_sequences')->where('prefix', $prefix)->where('year', $year)->update(['last_value' => $next]);

        return sprintf('%s-%d-%06d', $prefix, $year, $next);
    }
}
