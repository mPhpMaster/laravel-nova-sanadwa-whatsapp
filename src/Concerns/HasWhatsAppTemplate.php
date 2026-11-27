<?php

namespace MPhpMaster\NovaSanadwaWhatsApp\Concerns;

use MPhpMaster\NovaSanadwaWhatsApp\WhatsApp;

/**
 * For notifications: build the approved template sent when the customer's 24h window is closed.
 *
 *     public function whatsappTemplate($notifiable): ?array
 *     {
 *         return $this->whatsappTemplatePayload('order_status_update', [$this->order->number, '{site}', $status]);
 *     }
 *
 * "{site}" is replaced with the site name; config('whatsapp.templates.<name>') can rename a template.
 */
trait HasWhatsAppTemplate
{
    /** @param list<mixed> $params */
    protected function whatsappTemplatePayload(string $name, array $params): array
    {
        return static::whatsAppTemplate($name, $params);
    }

    /** @param list<mixed> $params */
    public static function whatsAppTemplate(string $name, array $params): array
    {
        $name = (string) (WhatsApp::get('templates.'.$name) ?: $name);
        $site = WhatsApp::siteName();

        return ['name' => $name, 'params' => array_map(
            fn ($v) => ($v = trim((string) preg_replace('/\s+/u', ' ', $v === '{site}' ? $site : (string) $v))) !== '' ? $v : '-',
            array_values($params),
        )];
    }
}
