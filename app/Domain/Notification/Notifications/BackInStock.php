<?php

declare(strict_types=1);

namespace App\Domain\Notification\Notifications;

use App\Domain\Catalog\Models\ProductVariant;
use Illuminate\Notifications\Messages\MailMessage;

/** "Stok gelince haber ver" — tek seferlik, talep edilen bilgilendirme; tanıtım içeriği eklenmez. */
class BackInStock extends StoreNotification
{
    public function __construct(public ProductVariant $variant)
    {
        parent::__construct();
    }

    public function code(): string
    {
        return 'stock.available';
    }

    protected function buildMail(object $notifiable): MailMessage
    {
        $product = $this->variant->product;
        $name = $product?->getTranslation('name', 'tr').($this->variant->optionValues->isNotEmpty() ? ' · '.$this->variant->optionLabel() : '');

        return (new MailMessage)
            ->subject(__('Beklediğiniz ürün stokta: :name', ['name' => $name]))
            ->line(__('Haber vermemizi istediğiniz **:name** yeniden stokta. Stoklar sınırlı olabilir.', ['name' => addcslashes(strip_tags($name), '*_[]`')]))
            ->action(__('Ürüne git'), route('store.product', $product->slug))
            ->line(__('Bu e-posta yalnızca bir kez, talebiniz üzerine gönderildi.'));
    }

    /** @return array<string, string> */
    protected function templateVars(object $notifiable): array
    {
        return ['urun' => (string) $this->variant->product->getTranslation('name', app()->getLocale())];
    }
}
