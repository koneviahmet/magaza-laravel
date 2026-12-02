<?php

declare(strict_types=1);

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

class CustomerSettings extends Settings
{
    public bool $registration_enabled;

    public int $deletion_grace_days;

    public bool $claim_guest_orders;

    public static function group(): string
    {
        return 'customer';
    }
}
