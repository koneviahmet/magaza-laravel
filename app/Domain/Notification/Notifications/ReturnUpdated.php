<?php

declare(strict_types=1);

namespace App\Domain\Notification\Notifications;

use App\Domain\Order\Enums\ReturnStatus;
use App\Domain\Order\Models\Order;
use App\Domain\Order\Models\ReturnRequest;
use Illuminate\Notifications\Messages\MailMessage;

class ReturnUpdated extends OrderNotification
{
    public function __construct(Order $order, public ReturnRequest $rma)
    {
        parent::__construct($order);
    }

    public function code(): string
    {
        return 'order.return';
    }

    protected function buildMail(object $notifiable): MailMessage
    {
        $mail = $this->mail(__('İade talebiniz: :status', ['status' => $this->rma->status->getLabel()]))
            ->line(__(':rma numaralı iade talebinizin durumu: **:status**', ['rma' => $this->rma->number, 'status' => $this->rma->status->getLabel()]));

        match ($this->rma->status) {
            ReturnStatus::Approved => $mail->line($this->rma->getAttribute('return_code')
                ? __('Ürünü kargo iade kodu `:code` ile ücretsiz gönderebilirsiniz.', ['code' => self::md((string) $this->rma->getAttribute('return_code'))])
                : __('Ürünü orijinal ambalajıyla gönderebilirsiniz.')),
            ReturnStatus::Refunded => $mail->line(__(':amount iade edildi. Bankanıza bağlı olarak hesabınıza yansıması birkaç gün sürebilir.', ['amount' => $this->rma->refund_amount?->format() ?? ''])),
            default => null,
        };

        if ($note = $this->rma->getAttribute('admin_note')) {
            $mail->line(self::md((string) $note));
        }

        return $mail->action(__('Siparişimi görüntüle'), $this->orderUrl());
    }

    /** @return array<string, string> */
    protected function templateVars(object $notifiable): array
    {
        return [...parent::templateVars($notifiable), 'iade_no' => $this->rma->number, 'iade_durumu' => (string) $this->rma->status->getLabel()];
    }
}
