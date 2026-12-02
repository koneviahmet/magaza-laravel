<?php

declare(strict_types=1);

namespace App\Domain\Notification\Notifications;

use App\Domain\Payment\Enums\PaymentMethod;
use App\Domain\Payment\Models\BankAccount;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Str;

/** Sipariş alındı. Havalede banka bilgileri, kapıda ödemede tahsilat notu; kartla ödemede ödeme alınınca gönderilir. */
class OrderConfirmation extends OrderNotification
{
    protected bool $mandatory = true; // mesafeli satış: sipariş teyidi

    public function code(): string
    {
        return 'order.placed';
    }

    protected function buildMail(object $notifiable): MailMessage
    {
        $mail = $this->mail(__('Siparişiniz alındı'))
            ->line(__(':no numaralı siparişiniz için teşekkür ederiz.', ['no' => $this->order->number]));

        if ($this->order->payment_method === PaymentMethod::BankTransfer->value) {
            $mail->line(__('Lütfen :amount tutarını aşağıdaki hesaplardan birine gönderin ve açıklamaya sipariş numaranızı yazın:', ['amount' => $this->order->grand_total->format()]));
            foreach (BankAccount::query()->where('is_active', true)->orderBy('sort_order')->get() as $account) {
                $mail->line("**{$account->bank_name}** — ".self::md($account->account_holder).' — `'.$account->formattedIban().'`');
            }
            if ($this->order->reserved_until) {
                $mail->line(__('Ödeme :date tarihine kadar ulaşmazsa sipariş iptal edilir.', ['date' => $this->order->reserved_until->timezone(config('app.timezone'))->format('d.m.Y H:i')]));
            }
        } elseif ($this->order->payment_method === PaymentMethod::CashOnDelivery->value) {
            $mail->line(__(':amount tutarını teslimatta kargo görevlisine ödeyebilirsiniz.', ['amount' => $this->order->grand_total->format()]));
        } else {
            $mail->line(__('Ödemeniz alındı.'));
        }

        $mail->line($this->summary())
            ->action(__('Siparişimi görüntüle'), $this->orderUrl())
            ->line(__('Ön bilgilendirme formu ve mesafeli satış sözleşmesinin onayladığınız hâli bu e-postanın ekindedir; sipariş sayfanızda da yer alır.'));

        // Kalıcı veri saklayıcısı: sipariş anında kaydedilen (değişmez) sözleşme metinleri ek olarak.
        foreach ($this->order->agreements()->get() as $agreement) {
            $html = '<!DOCTYPE html><html lang="tr"><head><meta charset="utf-8"><title>'.e($agreement->title).'</title></head><body>'
                .'<p>'.e($this->order->number).' · '.e($agreement->accepted_at->timezone(config('app.timezone'))->format('d.m.Y H:i')).'</p>'
                .$agreement->content_html.'</body></html>';
            $mail->attachData($html, Str::slug($agreement->title).'-'.$this->order->number.'.html', ['mime' => 'text/html']);
        }

        return $mail;
    }
}
