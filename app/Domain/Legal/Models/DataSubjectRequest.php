<?php

declare(strict_types=1);

namespace App\Domain\Legal\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * KVKK ilgili kişi başvurusu (md. 11). Yasal yanıt süresi `due_at` ile izlenir.
 *
 * @property string $reference
 * @property string $request_type
 * @property string $status
 * @property Carbon $due_at
 */
#[Guarded(['*'])]
class DataSubjectRequest extends Model
{
    public const array TYPES = [
        'info' => 'Kişisel verilerimin işlenip işlenmediğini öğrenmek',
        'access' => 'İşlenen verilerim hakkında bilgi / kopya talep etmek',
        'correction' => 'Eksik veya yanlış verilerin düzeltilmesi',
        'deletion' => 'Verilerimin silinmesi / yok edilmesi',
        'objection' => 'Otomatik analiz sonucuna itiraz / işlemenin durdurulması',
        'other' => 'Diğer',
    ];

    public const array STATUSES = ['received' => 'Alındı', 'in_progress' => 'İnceleniyor', 'answered' => 'Yanıtlandı', 'rejected' => 'Reddedildi'];

    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'answered_at' => 'datetime'];
    }

    public function isOverdue(): bool
    {
        return in_array($this->status, ['received', 'in_progress'], true) && $this->due_at->isPast();
    }
}
