<?php

namespace MPhpMaster\NovaSanadwaWhatsApp;

use Illuminate\Support\Facades\Http;
use MPhpMaster\NovaSanadwaWhatsApp\Models\WhatsappLog;
use MPhpMaster\NovaSanadwaWhatsApp\Support\Phone;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Minimal WhatsApp sender.
 *
 * Drivers:
 *  - log      : write the message to the log (default, no external calls)
 *  - ultramsg : POST {base_url}/{instance}/messages/chat  (token, to, body)
 *  - generic  : POST {base_url} with token, to, body (+ instance) for UltraMsg-like gateways
 *  - sanadwa  : SanadWA WhatsApp Business API (https://developers.sanadwa.com): Bearer `token` (pk_live_…),
 *               sender `phone_number_id`. Free text only reaches a customer who wrote in the last 24h; otherwise
 *               the event's template (send(..., $template)) or the general `message_template`
 *               ({{1}} = site name, {{2}} = the text) is used. Codes use `otp_template`.
 *
 * Config: config('whatsapp') with WhatsApp::resolveSettingsUsing() values on top. Every send is recorded in the
 * message log. Never throws: failures are logged as warnings and kept in $lastError.
 */
class WhatsAppClient
{
    public function config(): array
    {
        return WhatsApp::config();
    }

    /** True when a real (non-log) driver has the credentials it needs. */
    public function isConfigured(): bool
    {
        $c = $this->config();

        return match ($c['driver']) {
            'log' => true,
            'ultramsg' => filled($c['base_url'] ?? null) && filled($c['instance'] ?? null) && filled($c['token'] ?? null),
            'generic' => filled($c['base_url'] ?? null),
            'sanadwa' => filled($c['token'] ?? null) && filled($c['phone_number_id'] ?? null),
            default => false,
        };
    }

    public static function normalizeNumber(?string $to): string
    {
        return Phone::normalize($to);
    }

    public const SANADWA_URL = 'https://api.sanadwa.com/v1';

    /** Filled by the last send, for the message log. */
    protected ?string $lastMessageId = null;

    protected ?string $lastTemplate = null;

    protected ?string $lastStatus = null;

    /**
     * Template used when the customer's 24h window is closed, for this send only: ['name' => …, 'params' => [...]]
     * (per-event utility templates of notifications). Without it the general `message_template` is used.
     */
    protected ?array $fallbackTemplate = null;

    /** Send a text message (recorded in the message log). Returns true on (apparent) success. */
    public function send(?string $to, string $body, array $log = [], ?array $template = null): bool
    {
        $this->resetLast();
        $this->fallbackTemplate = filled($template['name'] ?? null) ? $template : null;
        try {
            $ok = $this->deliver($to, $body);
        } finally {
            $this->fallbackTemplate = null;
        }
        $this->log($to, $body, $ok, $log + ['kind' => $this->lastTemplate ? 'template' : 'text']);

        return $ok;
    }

    /**
     * Send an image (public https URL) with an optional caption. SanadWA has no free-form media endpoint, so it always
     * goes through the approved `image_template` (image header, {{1}} = site name, {{2}} = caption).
     */
    public function sendImage(?string $to, string $imageUrl, string $caption = '', array $log = []): bool
    {
        $this->resetLast();
        $ok = $this->deliverImage($to, $imageUrl, $caption);
        $this->log($to, $caption, $ok, $log + ['kind' => 'image', 'media_url' => $imageUrl]);

        return $ok;
    }

    /** Send an approved template with its {{n}} values; recorded like every send. */
    public function sendTemplate(?string $to, string $template, array $params = [], array $log = [], ?string $imageUrl = null): bool
    {
        $this->resetLast();
        $c = $this->config();
        $number = static::normalizeNumber($to);
        $ok = $c['driver'] === 'sanadwa' && $number !== '' && $this->isConfigured()
            && $this->sanadwaTemplate($c, $number, $template, $params, $imageUrl
                ? [['type' => 'header', 'parameters' => [['type' => 'image', 'image' => ['link' => $imageUrl]]]]] : []);
        if (! $ok && ! $this->lastError) {
            $this->lastError = $c['driver'] !== 'sanadwa' ? 'driver_not_sanadwa' : ($number === '' ? 'no number' : 'not configured');
        }
        $this->lastTemplate = $template;
        $this->log($to, implode(' | ', array_map('strval', $params)), $ok, $log + ['kind' => $imageUrl ? 'image' : 'template', 'media_url' => $imageUrl]);

        return $ok;
    }

    /** Last provider message id (wamid), for the diagnostics page. */
    public function lastMessageId(): ?string
    {
        return $this->lastMessageId;
    }

    /** Raw SanadWA GET (health, balance, templates, phone numbers) for the diagnostics page. Never throws. */
    public function sanadwaGet(string $path, array $query = []): array
    {
        $c = $this->config();
        if (blank($c['token'] ?? null)) {
            return ['ok' => false, 'status' => null, 'error' => 'no API key'];
        }
        $started = microtime(true);
        try {
            $r = $this->sanadwa($c)->get($path, $query);

            return ['ok' => $r->successful(), 'status' => $r->status(), 'ms' => (int) round((microtime(true) - $started) * 1000), 'json' => $r->json(), 'body' => $r->json() === null ? mb_substr($r->body(), 0, 2000) : null];
        } catch (Throwable $e) {
            return ['ok' => false, 'status' => null, 'ms' => (int) round((microtime(true) - $started) * 1000), 'error' => $e->getMessage()];
        }
    }

    /** Send a verification code; the log keeps the text with the code hidden. */
    public function sendCode(?string $to, string $code, string $text, array $log = []): bool
    {
        $this->resetLast();
        $ok = $this->deliverCode($to, $code, $text);
        $this->log($to, str_replace($code, '••••••', $text), $ok, $log + ['kind' => 'code']);

        return $ok;
    }

    protected function resetLast(): void
    {
        $this->lastError = $this->lastMessageId = $this->lastTemplate = $this->lastStatus = null;
    }

    protected function log(?string $to, string $body, bool $ok, array $extra): void
    {
        WhatsappLog::record($extra + [
            'direction' => 'out',
            'phone' => static::normalizeNumber($to) ?: $to,
            'template' => $this->lastTemplate,
            'body' => mb_substr($body, 0, 4000),
            'status' => $ok ? ($this->lastStatus ?? 'sent') : 'failed',
            'provider_message_id' => $this->lastMessageId,
            'error' => $ok ? null : ($this->lastError ?: (blank(static::normalizeNumber($to)) ? 'no number' : 'not sent')),
            'driver' => $this->config()['driver'],
            'status_at' => now(),
        ]);
    }

    /** Why the last send failed (for the panel), or null. */
    public ?string $lastError = null;

    /**
     * Send a verification code. SanadWA: the approved authentication template `otp_template` with the code as {{1}};
     * other drivers (or no template set): $text as a normal message.
     */
    protected function deliverCode(?string $to, string $code, string $text): bool
    {
        $c = $this->config();
        if ($c['driver'] === 'sanadwa' && filled($c['otp_template'] ?? null)) {
            $to = static::normalizeNumber($to);

            return $to !== '' && $this->isConfigured() && $this->sanadwaTemplate($c, $to, (string) $c['otp_template'], [$code]);
        }

        return $this->deliver($to, $text);
    }

    /** The site name passed as {{1}} of the general templates (their fixed text never names the site). */
    public static function siteName(): string
    {
        return WhatsApp::siteName();
    }

    protected function deliverImage(?string $to, string $imageUrl, string $caption): bool
    {
        $this->lastError = null;
        $c = $this->config();
        $number = static::normalizeNumber($to);
        if ($number === '') {
            return false;
        }

        if ($c['driver'] === 'sanadwa') {
            if (! $this->isConfigured()) {
                return false;
            }
            $template = (string) ($c['image_template'] ?? '');
            if ($template === '') {
                $this->lastError = 'no_image_template';

                return false;
            }

            return $this->sanadwaTemplate($c, $number, $template, [static::siteName(), filled(trim($caption)) ? $caption : '-'], [
                ['type' => 'header', 'parameters' => [['type' => 'image', 'image' => ['link' => $imageUrl]]]],
            ]);
        }

        if ($c['driver'] === 'ultramsg' && $this->isConfigured()) {
            try {
                $response = Http::asForm()->timeout((int) ($c['timeout'] ?? 15))->post(
                    rtrim((string) $c['base_url'], '/').'/'.trim((string) $c['instance'], '/').'/messages/image',
                    ['token' => $c['token'] ?? null, 'to' => $number, 'image' => $imageUrl, 'caption' => $caption]
                );
                if ($response->successful()) {
                    return true;
                }
                $this->lastError = 'HTTP '.$response->status();
            } catch (Throwable $e) {
                $this->lastError = $e->getMessage();
            }

            return false;
        }

        // log / generic: the caption with the image link.
        return $this->deliver($to, trim($caption."\n".$imageUrl));
    }

    protected function deliver(?string $to, string $body): bool
    {
        $this->lastError = null;
        $to = static::normalizeNumber($to);
        if ($to === '' || trim($body) === '') {
            return false;
        }

        $c = $this->config();

        try {
            if ($c['driver'] === 'log') {
                Log::info('[whatsapp:log] to '.$to, ['body' => $body]);
                $this->lastStatus = 'logged';

                return true;
            }

            if (! $this->isConfigured()) {
                Log::warning('[whatsapp] driver "'.$c['driver'].'" is not configured; message skipped.', ['to' => $to]);

                return false;
            }

            if ($c['driver'] === 'sanadwa') {
                return $this->sanadwaText($c, $to, $body);
            }

            $base = rtrim((string) $c['base_url'], '/');
            $url = $c['driver'] === 'ultramsg'
                ? $base.'/'.trim((string) $c['instance'], '/').'/messages/chat'
                : $base;

            $payload = ['token' => $c['token'] ?? null, 'to' => $to, 'body' => $body];
            if ($c['driver'] === 'generic' && filled($c['instance'] ?? null)) {
                $payload['instance'] = $c['instance'];
            }

            $response = Http::asForm()
                ->timeout((int) ($c['timeout'] ?? 10))
                ->post($url, $payload);

            if ($response->failed()) {
                Log::warning('[whatsapp] send failed', ['status' => $response->status(), 'body' => mb_substr($response->body(), 0, 500)]);
                $this->lastError = 'HTTP '.$response->status();

                return false;
            }

            return true;
        } catch (Throwable $e) {
            Log::warning('[whatsapp] send error: '.$e->getMessage());
            $this->lastError = $e->getMessage();

            return false;
        }
    }

    protected function sanadwa(array $c): \Illuminate\Http\Client\PendingRequest
    {
        // A base_url meant for another gateway is ignored; only a SanadWA address overrides the official one.
        $url = str_contains((string) ($c['base_url'] ?? ''), 'sanadwa') ? (string) $c['base_url'] : self::SANADWA_URL;

        return Http::baseUrl(rtrim($url, '/'))
            ->withToken((string) $c['token'])
            ->withHeaders(['Idempotency-Key' => (string) \Illuminate\Support\Str::uuid()])
            ->acceptJson()->asJson()
            ->timeout((int) ($c['timeout'] ?? 15));
    }

    /** Free text; when the customer's 24h window is closed, falls back to the general template (text as {{1}}). */
    protected function sanadwaText(array $c, string $to, string $body): bool
    {
        $response = $this->sanadwa($c)->post('/messages/text', [
            'phone_number_id' => (string) $c['phone_number_id'],
            'to_phone' => '+'.$to,
            'text' => $body,
        ]);
        if ($response->successful()) {
            $this->lastMessageId = $response->json('message_id');

            return true;
        }
        if ($response->json('code') === 'customer_service_window_closed' && $this->fallbackTemplate) {
            return $this->sanadwaTemplate($c, $to, (string) $this->fallbackTemplate['name'], (array) ($this->fallbackTemplate['params'] ?? []));
        }
        if ($response->json('code') === 'customer_service_window_closed' && filled($c['message_template'] ?? null)) {
            return $this->sanadwaTemplate($c, $to, (string) $c['message_template'], [static::siteName(), $body]);
        }

        return $this->sanadwaFailed($response);
    }

    /** $header: extra WhatsApp Cloud API components (e.g. an image header); the body variables are then sent as components too. */
    protected function sanadwaTemplate(array $c, string $to, string $template, array $params, array $header = []): bool
    {
        $this->lastError = null;
        $this->lastTemplate = $template;
        // Meta refuses newlines, tabs and long runs of spaces inside a template variable: one line, max 1000 chars.
        $params = array_values(array_map(fn ($p) => mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $p)), 0, 1000), $params));
        $payload = [
            'phone_number_id' => (string) $c['phone_number_id'],
            'to_phone' => '+'.$to,
            'template_name' => $template,
            'template_language' => ($c['template_language'] ?? null) ?: 'ar',
            'template_params' => $params,
        ];
        if ($header) {
            // template_components replaces template_params, so the body variables go in it as well.
            $payload['template_components'] = [...$header, ['type' => 'body', 'parameters' => array_map(fn ($p) => ['type' => 'text', 'text' => $p], $params)]];
        }
        try {
            $response = $this->sanadwa($c)->post('/messages/template', $payload);
        } catch (Throwable $e) {
            Log::warning('[whatsapp:sanadwa] send error: '.$e->getMessage());
            $this->lastError = $e->getMessage();

            return false;
        }

        if ($response->successful()) {
            $this->lastMessageId = $response->json('message_id');

            return true;
        }

        return $this->sanadwaFailed($response);
    }

    protected function sanadwaFailed(\Illuminate\Http\Client\Response $response): bool
    {
        $code = (string) ($response->json('code') ?? 'HTTP '.$response->status());
        Log::warning('[whatsapp:sanadwa] send failed', ['status' => $response->status(), 'code' => $code, 'message' => $response->json('message')]);
        // Meta #132001: the template is not approved yet (or the name/language is wrong).
        if ($code === 'send_failed' && (str_contains((string) $response->json('message'), '132001') || (string) $response->json('upstream_code') === '132001')) {
            $code = 'template_pending';
        }
        $known = 'whatsapp::whatsapp.errors.'.$code;
        $text = \Illuminate\Support\Facades\Lang::has($known) ? __($known) : ($response->json('message_ar') ?? $response->json('message'));
        $this->lastError = $code.(filled($text) ? ': '.$text : '');

        return false;
    }
}
