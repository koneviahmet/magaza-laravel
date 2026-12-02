<?php

declare(strict_types=1);

namespace App\Domain\Content\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notifiable;

/** @property int $id @property string $email @property string $status */
#[Guarded(['*'])]
class NewsletterSubscriber extends Model
{
    use Notifiable;

    protected function casts(): array
    {
        return ['confirmed_at' => 'datetime', 'unsubscribed_at' => 'datetime'];
    }
}
