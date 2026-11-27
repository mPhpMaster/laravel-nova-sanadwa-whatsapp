<?php

namespace MPhpMaster\NovaSanadwaWhatsApp\Channels;

use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use MPhpMaster\NovaSanadwaWhatsApp\WhatsAppClient;
use Throwable;

/**
 * Notification channel ("whatsapp" or this class in via()). The notification implements
 * toWhatsApp($notifiable): string and, optionally, whatsappTemplate($notifiable): ?array
 * (['name' => ..., 'params' => [...]]), used when the customer's 24h window is closed.
 * The recipient comes from routeNotificationFor('whatsapp'), falling back to the notifiable's phone.
 */
class WhatsAppChannel
{
    public function __construct(protected WhatsAppClient $client) {}

    public function send(mixed $notifiable, Notification $notification): void
    {
        if (! method_exists($notification, 'toWhatsApp')) {
            return;
        }

        try {
            $to = method_exists($notifiable, 'routeNotificationFor')
                ? $notifiable->routeNotificationFor('whatsapp', $notification)
                : null;
            $to ??= $notifiable->phone ?? null;
            if (blank($to)) {
                return;
            }

            $template = method_exists($notification, 'whatsappTemplate') ? $notification->whatsappTemplate($notifiable) : null;
            $userModel = config('whatsapp.user_model');
            $userId = $userModel && $notifiable instanceof $userModel ? $notifiable->getKey() : null;

            $this->client->send((string) $to, (string) $notification->toWhatsApp($notifiable), ['user_id' => $userId, 'sent_by' => null], $template);
        } catch (Throwable $e) {
            Log::warning('[whatsapp] channel error: '.$e->getMessage());
        }
    }
}
