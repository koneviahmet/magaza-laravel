<?php

declare(strict_types=1);

namespace Plugins\WhatsappDestek;

use App\Support\Plugins\AbstractPlugin;
use App\View\Data\ProductPage;
use Illuminate\Contracts\View\View;

/**
 * WhatsApp destek (örnek eklenti, Faz 22.7): yalnızca kanca + ayar + blok. Dış istek yapmaz; bağlantı wa.me'ye gider.
 */
final class Plugin extends AbstractPlugin
{
    protected function bootPlugin(): void
    {
        if (self::link($this->phone(), '') === null) {
            return; // numara girilmeden hiçbir şey gösterilmez
        }

        if ($this->setting('floating') === true) {
            $this->action('body.close', fn (): View => $this->view('button', [
                'url' => self::link($this->phone(), (string) $this->setting('message')),
                'left' => $this->setting('position') === 'left',
            ]));
        }

        if ($this->setting('product_link') === true) {
            $this->action('product.after_add_to_cart', fn (ProductPage $product): View => $this->view('product', [
                'url' => self::link($this->phone(), __('Merhaba, bu ürün hakkında bilgi almak istiyorum: :name :url', ['name' => $product->card->name, 'url' => url($product->card->url)])),
            ]));
        }
    }

    /** https://wa.me/{numara}?text=… — numara 10–15 rakam değilse null. */
    public static function link(string $phone, string $message): ?string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (strlen($digits) < 10 || strlen($digits) > 15) {
            return null;
        }

        return 'https://wa.me/'.$digits.($message !== '' ? '?text='.rawurlencode($message) : '');
    }

    private function phone(): string
    {
        return (string) $this->setting('phone', '');
    }
}
