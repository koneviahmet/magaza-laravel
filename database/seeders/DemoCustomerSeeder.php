<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Customer\Models\Customer;
use Illuminate\Database\Seeder;

/**
 * YALNIZCA YEREL DENEME: mağaza tarafında giriş yapılabilen örnek müşteri.
 * Canlıda çalıştırılmaz (SECURITY.md yayın öncesi kontrol listesi).
 */
class DemoCustomerSeeder extends Seeder
{
    public const string EMAIL = 'musteri@example.com';

    public const string PASSWORD = 'Deneme-Musteri-2026';

    public function run(): void
    {
        if (app()->isProduction()) {
            return;
        }

        $customer = Customer::query()->firstOrNew(['email' => self::EMAIL]);
        $customer->fill(['first_name' => 'Deneme', 'last_name' => 'Müşteri', 'password' => self::PASSWORD]);
        $customer->forceFill(['email_verified_at' => now(), 'status' => 'active'])->save();
    }
}
