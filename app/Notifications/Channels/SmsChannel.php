<?php

namespace App\Notifications\Channels;

use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;

/**
 * Canal SMS. Par défaut (SMS_DRIVER=log), le message est écrit dans
 * storage/logs/sms.log : il suffit de brancher ici l'API d'un opérateur
 * (Orange, Moov, agrégateur) pour un envoi réel.
 */
class SmsChannel
{
    public function send(object $notifiable, Notification $notification): void
    {
        $to = $notifiable->routeNotificationFor('sms', $notification);
        if (! $to || ! method_exists($notification, 'toSms')) {
            return;
        }

        $message = $notification->toSms($notifiable);

        match (config('services.sms.driver', 'log')) {
            // Tests : messages gardés en mémoire, rien n'est écrit ni envoyé.
            'array' => self::$sent[] = ['to' => $to, 'message' => $message],
            default => Log::build(['driver' => 'single', 'path' => storage_path('logs/sms.log')])
                ->info("SMS vers {$to} : {$message}"),
        };
    }

    /** @var list<array{to:string, message:string}> */
    public static array $sent = [];
}
