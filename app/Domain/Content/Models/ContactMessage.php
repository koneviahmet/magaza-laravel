<?php

declare(strict_types=1);

namespace App\Domain\Content\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property int $id @property string $name @property string $email @property string $subject @property string $message @property string $status */
#[Guarded(['*'])]
class ContactMessage extends Model
{
    public const array STATUSES = ['new' => 'Yeni', 'read' => 'Okundu', 'replied' => 'Yanıtlandı', 'spam' => 'Spam'];

    /** @return BelongsTo<User, $this> */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
