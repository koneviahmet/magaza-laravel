<?php

declare(strict_types=1);

namespace App\Support\Auth;

enum Permissions: string
{
    case ManageSettings = 'manage settings';
    case ManageUsers = 'manage users';
    case ViewActivity = 'view activity';
    case ViewSystem = 'view system';        // Horizon, loglar
    case ManageCatalog = 'manage catalog';
    case ManageContent = 'manage content';
    case ManagePromotions = 'manage promotions';
    case ViewOrders = 'view orders';
    case ManageOrders = 'manage orders';
    case ViewCustomers = 'view customers';
    case ManageCustomers = 'manage customers';
    case ViewReports = 'view reports';
    case ManagePayments = 'manage payments';

    public function label(): string
    {
        return match ($this) {
            self::ManageSettings => 'Ayarları yönet',
            self::ManageUsers => 'Yöneticileri yönet',
            self::ViewActivity => 'Aktivite kaydını gör',
            self::ViewSystem => 'Sistem (kuyruk, loglar)',
            self::ManageCatalog => 'Kataloğu yönet',
            self::ManageContent => 'İçeriği yönet',
            self::ManagePromotions => 'Kampanyaları yönet',
            self::ViewOrders => 'Siparişleri gör',
            self::ManageOrders => 'Siparişleri yönet',
            self::ViewCustomers => 'Müşterileri gör',
            self::ManageCustomers => 'Müşterileri yönet',
            self::ViewReports => 'Raporları gör',
            self::ManagePayments => 'Ödemeleri yönet (havale onayı, iade)',
        };
    }
}
