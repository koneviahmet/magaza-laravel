<?php

declare(strict_types=1);

namespace Plugins\Webhook\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $uuid
 * @property string $event
 * @property string|null $reference
 * @property string $url
 * @property bool $success
 * @property int|null $status_code
 * @property int $attempts
 * @property string|null $error
 * @property array<string, mixed> $payload
 */
#[Guarded(['id'])]
#[Table(name: 'plg_webhook_deliveries')]
class Delivery extends Model
{
    protected function casts(): array
    {
        return ['success' => 'boolean', 'payload' => 'array'];
    }
}
