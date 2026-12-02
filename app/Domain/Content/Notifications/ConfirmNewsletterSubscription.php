<?php

declare(strict_types=1);

namespace App\Domain\Content\Notifications;

use App\Domain\Content\Models\NewsletterSubscriber;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/** Bülten onay e-postası (Faz 12'de markalı şablona geçer). */
class ConfirmNewsletterSubscription extends Notification
{
    /** @return list<string> */
    public function via(NewsletterSubscriber $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(NewsletterSubscriber $notifiable): MailMessage
    {
        $url = URL::temporarySignedRoute('store.newsletter.confirm', now()->addDays(3), ['subscriber' => $notifiable->id]);

        return (new MailMessage)
            ->subject(__(':store bülten aboneliğinizi onaylayın', ['store' => store()->name()]))
            ->line(__('Bültenimize abone olmak için aşağıdaki düğmeye tıklayın. Siz istemediyseniz bu e-postayı yok sayabilirsiniz.'))
            ->action(__('Aboneliği onayla'), $url);
    }

    public static function unsubscribeUrl(NewsletterSubscriber $subscriber): string
    {
        return URL::signedRoute('store.newsletter.unsubscribe', ['subscriber' => $subscriber->id]);
    }
}
