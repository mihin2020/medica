<?php

namespace App\Notifications;

use App\Models\NotificationChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Notification unique de la plateforme. Les canaux (plateforme, e-mail, SMS)
 * dépendent du réglage de l'événement dans l'administration.
 */
class PlatformNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $event,
        public readonly string $title,
        public readonly string $body,
        public readonly ?string $url = null,
        public readonly string $tone = 'info',
    ) {}

    public function via(object $notifiable): array
    {
        $channels = NotificationChannel::viaFor($this->event);

        return array_values(array_filter($channels, function (string $channel) use ($notifiable) {
            if ($notifiable instanceof AnonymousNotifiable) {
                return isset($notifiable->routes[$channel]);
            }

            return match ($channel) {
                'mail' => ! empty($notifiable->email),
                'sms' => ! empty($notifiable->phone),
                default => true,
            };
        }));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'event' => $this->event,
            'title' => $this->title,
            'body' => $this->body,
            'url' => $this->url,
            'tone' => $this->tone,
            'channels' => array_values(array_diff($this->via($notifiable), ['database'])),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('[MEDICA FASO] '.$this->title)
            ->greeting('Bonjour,')
            ->line($this->body);

        if ($this->url) {
            $mail->action('Ouvrir dans la plateforme', $this->url);
        }

        return $mail->salutation('MEDICA FASO · Maintenance biomédicale');
    }

    public function toSms(object $notifiable): string
    {
        return mb_strimwidth('MEDICA FASO : '.$this->title.'. '.$this->body, 0, 300, '…');
    }
}
