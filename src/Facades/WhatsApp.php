<?php

namespace MPhpMaster\NovaSanadwaWhatsApp\Facades;

use Illuminate\Support\Facades\Facade;
use MPhpMaster\NovaSanadwaWhatsApp\WhatsAppClient;

/**
 * @method static bool send(?string $to, string $body, array $log = [], ?array $template = null)
 * @method static bool sendImage(?string $to, string $imageUrl, string $caption = '', array $log = [])
 * @method static bool sendTemplate(?string $to, string $template, array $params = [], array $log = [], ?string $imageUrl = null)
 * @method static bool sendCode(?string $to, string $code, string $text, array $log = [])
 * @method static bool isConfigured()
 * @method static string|null lastMessageId()
 *
 * @see WhatsAppClient
 */
class WhatsApp extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return WhatsAppClient::class;
    }
}
